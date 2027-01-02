<?php

namespace App\Services\Telegram\Handlers;

use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\PaymentGateway;
use App\Models\TelegramLog;
use App\Models\TelegramUser;
use App\Services\Family\FamilyBillingService;
use App\Services\Payment\Adapters\ManualQrisGatewayAdapter;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Telegram\TelegramApiClient;
use App\Services\Telegram\TelegramConfigService;
use App\Services\Telegram\TelegramQrImageService;
use App\Support\Formatters;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class FamilyMemberHandler
{
    public function __construct(
        protected TelegramApiClient $api,
        protected TelegramConfigService $config,
        protected TelegramQrImageService $qrImage,
        protected FamilyBillingService $billing,
        protected RouterProviderManager $routers,
        protected PaymentGatewayManager $gateways,
    ) {}

    /**
     * Auto-link a FamilyMember from deep-link `/start m_<ACCESS_CODE>_<HMAC_TOKEN>`.
     */
    public function handleDeepLink(TelegramUser $user, string $param): bool
    {
        if (! str_starts_with($param, 'm_')) {
            return false;
        }

        // Token is always the last segment after the last underscore
        $withoutPrefix = substr($param, 2);
        $lastUnderscore = strrpos($withoutPrefix, '_');
        if ($lastUnderscore === false) {
            return false;
        }

        $code = strtoupper(trim(substr($withoutPrefix, 0, $lastUnderscore)));
        $token = trim(substr($withoutPrefix, $lastUnderscore + 1));

        $member = FamilyMember::query()
            ->whereRaw('UPPER(access_code) = ?', [$code])
            ->first();

        if (! $member || ! $member->verifyDirectToken($token)) {
            $this->api->sendMessage(
                $user->telegram_chat_id,
                '❌ Tautan akses Member Keluarga tidak valid atau token tidak cocok.',
                ['inline_keyboard' => [[['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']]]]
            );

            return true;
        }

        $user->forceFill([
            'family_member_id' => $member->id,
            'phone_wa' => $member->phone_wa ?: $user->phone_wa,
        ])->save();
        $user->clearState();

        $this->api->sendMessage($user->telegram_chat_id, "✅ Akun <b>".e($member->family_name)."</b> (<code>{$member->access_code}</code>) berhasil ditautkan ke Telegram Anda!");
        $this->showDashboard($user);

        return true;
    }

    public function handleCallback(TelegramUser $user, string $data, ?int $messageId = null): void
    {
        if (! $this->config->isMemberEnabled()) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Portal Member via Telegram sementara dinonaktifkan.');

            return;
        }

        if ($data === 'fam:portal') {
            if (! $user->family_member_id) {
                $this->startLinkFlow($user, $messageId);

                return;
            }
            $this->showDashboard($user, $messageId);

            return;
        }

        if ($data === 'fam:link_start') {
            $this->startLinkFlow($user, $messageId);

            return;
        }

        if ($data === 'fam:unlink') {
            $user->forceFill(['family_member_id' => null])->save();
            $user->clearState();
            $this->api->sendMessage($user->telegram_chat_id, '🚪 Tautan akun Member Keluarga telah diputus.', ['inline_keyboard' => [
                [['text' => '🔗 Tautkan Akun Lain', 'callback_data' => 'fam:link_start']],
                [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']],
            ]]);

            return;
        }

        if ($data === 'fam:pay_now') {
            $this->initiateFamilyPayment($user);

            return;
        }

        if (str_starts_with($data, 'fam:inv_chk:')) {
            $invId = (int) substr($data, strlen('fam:inv_chk:'));
            $this->checkInvoiceStatus($user, $invId);

            return;
        }

        if (str_starts_with($data, 'fam:inv_proof:')) {
            $invId = (int) substr($data, strlen('fam:inv_proof:'));
            $invoice = FamilyInvoice::query()->where('family_member_id', $user->family_member_id)->find($invId);
            if (! $invoice || $invoice->status === 'paid') {
                $this->api->sendMessage($user->telegram_chat_id, 'ℹ️ Tagihan ini sudah lunas atau tidak ditemukan.');

                return;
            }
            $user->setState('awaiting_family_proof', ['invoice_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number]);
            $this->api->sendMessage(
                $user->telegram_chat_id,
                "📸 <b>Kirim Bukti Pembayaran Tagihan</b>\n\nSilakan kirim <b>foto atau dokumen</b> bukti transfer untuk tagihan <code>{$invoice->invoice_number}</code> (<b>".Formatters::rupiah($invoice->amount_idr).'</b>).',
                ['inline_keyboard' => [[['text' => '❌ Batal', 'callback_data' => 'fam:portal']]]]
            );

            return;
        }

        if ($data === 'fam:history') {
            $this->showInvoiceHistory($user, $messageId);
        }
    }

    public function startLinkFlow(TelegramUser $user, ?int $messageId = null): void
    {
        $user->setState('awaiting_family_identifier', []);
        $text = "🏠 <b>Tautkan Akun Member Keluarga TRINET</b>\n\n"
            ."Ketik <b>Kode Akses Keluarga</b> Anda (contoh: <code>KEL-D11</code> atau <code>KEL-BUDI</code>) atau <b>Nomor WhatsApp</b> yang terdaftar:";
        $markup = ['inline_keyboard' => [[['text' => '⬅️ Kembali ke Menu', 'callback_data' => 'cust:menu']]]];

        if ($messageId) {
            $this->api->editMessageText($user->telegram_chat_id, $messageId, $text, $markup);
        } else {
            $this->api->sendMessage($user->telegram_chat_id, $text, $markup);
        }
    }

    public function handleLinkText(TelegramUser $user, string $text): void
    {
        $input = trim($text);

        if ($user->state === 'awaiting_family_identifier') {
            $clean = strtoupper($input);
            $digits = preg_replace('/\D+/', '', $input) ?? '';
            if (str_starts_with($digits, '0')) {
                $digits = '62'.substr($digits, 1);
            }

            $member = FamilyMember::query()
                ->whereRaw('UPPER(access_code) = ?', [$clean])
                ->when(strlen($digits) >= 8, fn ($q) => $q->orWhere('phone_wa', $digits)->orWhere('phone_wa', '0'.substr($digits, 2)))
                ->first();

            if (! $member) {
                $this->api->sendMessage(
                    $user->telegram_chat_id,
                    '❌ Kode Keluarga atau Nomor WhatsApp tidak ditemukan. Silakan periksa kembali dan ketik ulang:',
                    ['inline_keyboard' => [[['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']]]]
                );

                return;
            }

            if ($member->pin_hash) {
                $user->setState('awaiting_family_pin', ['member_id' => $member->id]);
                $this->api->sendMessage($user->telegram_chat_id, '🔐 Akun ini dilindungi PIN. Masukkan <b>PIN Member</b> Anda:');

                return;
            }

            $user->forceFill([
                'family_member_id' => $member->id,
                'phone_wa' => $member->phone_wa ?: $user->phone_wa,
            ])->save();
            $user->clearState();
            $this->showDashboard($user);

            return;
        }

        if ($user->state === 'awaiting_family_pin') {
            $memberId = (int) ($user->state_payload['member_id'] ?? 0);
            $member = FamilyMember::query()->find($memberId);
            if (! $member || ! $member->pin_hash || ! password_verify($input, $member->pin_hash)) {
                $this->api->sendMessage($user->telegram_chat_id, '❌ PIN tidak cocok. Silakan coba lagi atau tekan /start untuk batal.');

                return;
            }

            $user->forceFill([
                'family_member_id' => $member->id,
                'phone_wa' => $member->phone_wa ?: $user->phone_wa,
            ])->save();
            $user->clearState();
            $this->showDashboard($user);
        }
    }

    public function showDashboard(TelegramUser $user, ?int $messageId = null): void
    {
        $member = $user->familyMember()->with(['package', 'router'])->first();
        if (! $member) {
            $this->startLinkFlow($user, $messageId);

            return;
        }

        $statusLabels = [
            'active' => '🟢 Aktif',
            'due_soon' => '🔵 Mendekati Jatuh Tempo',
            'grace_period' => '🟡 Masa Tenggang',
            'isolated' => '🔴 Soft-Isolir (1 Mbps)',
            'suspended' => '⛔ Dinonaktifkan',
        ];
        $statusText = $statusLabels[$member->status] ?? strtoupper($member->status);
        $daysLeft = $member->daysUntilDue();
        $daysLabel = $daysLeft >= 0 ? "Sisa {$daysLeft} hari" : 'Terlambat '.abs($daysLeft).' hari';

        // Live Router Connection Status (PPPoE live IP/Uptime OR Hotspot active devices)
        $routerLine = $this->resolveLiveConnectionLine($member);

        $openInv = FamilyInvoice::query()
            ->where('family_member_id', $member->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->latest('id')
            ->first();

        $text = "🏠 <b>Portal Member Keluarga TRINET</b>\n\n"
            .'• Keluarga: <b>'.e($member->family_name)."</b>\n"
            .'• Alamat: '.e($member->address_note ?: '-')."\n"
            ."• Kode Akses: <code>{$member->access_code}</code>\n"
            ."• Status Akun: <b>{$statusText}</b>\n"
            .'• Paket: <b>'.e($member->package?->name ?? 'Custom Plan').'</b> ('.Formatters::mbpsNumber($member->effectiveDownloadMbps())." Mbps)\n"
            ."• Koneksi Live: {$routerLine}\n"
            .'• Tagihan Bulanan: <b>'.Formatters::rupiah($member->monthly_price_idr)."</b>\n"
            .'• Jatuh Tempo: <b>'.($member->next_due_date?->format('d M Y') ?? '-')."</b> ({$daysLabel})";

        if ($openInv) {
            $text .= "\n\n⚠️ <b>Tagihan Terbuka:</b> <code>{$openInv->invoice_number}</code> — <b>".Formatters::rupiah($openInv->amount_idr).'</b>';
        }

        $markup = ['inline_keyboard' => [
            [['text' => '💳 Bayar Tagihan Sekarang', 'callback_data' => 'fam:pay_now']],
            [
                ['text' => '🔄 Refresh Status', 'callback_data' => 'fam:portal'],
                ['text' => '🧾 Riwayat Tagihan', 'callback_data' => 'fam:history'],
            ],
            [['text' => '🌐 Buka Portal Web', 'url' => $member->directPortalUrl()]],
            [
                ['text' => '🚪 Putuskan Tautan', 'callback_data' => 'fam:unlink'],
                ['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu'],
            ],
        ]];

        if ($messageId) {
            $res = $this->api->editMessageText($user->telegram_chat_id, $messageId, $text, $markup);
            if (! empty($res['ok'])) {
                return;
            }
        }
        $this->api->sendMessage($user->telegram_chat_id, $text, $markup);
    }

    /**
     * Supports on-time AND early payment (before H-5), reusing FamilyBillingService::generateInvoice + createInvoicePaymentSession.
     */
    public function initiateFamilyPayment(TelegramUser $user): void
    {
        $member = $user->familyMember()->with('package')->first();
        if (! $member) {
            $this->startLinkFlow($user);

            return;
        }

        try {
            $invoice = FamilyInvoice::query()
                ->where('family_member_id', $member->id)
                ->whereIn('status', ['unpaid', 'overdue'])
                ->latest('id')
                ->first() ?? $this->billing->generateInvoice($member);

            $session = $this->billing->createInvoicePaymentSession($invoice);
            $invoice->refresh();

            // Check if manual_qris is configured even when auto gateway is not active
            $qrisPayload = $session['qris_payload'] ?? $invoice->qris_payload;
            $qrisImageUrl = $session['qris_image_url'] ?? $invoice->qris_image_url;
            $provider = $session['provider'] ?? $invoice->payment_gateway;

            if (empty($qrisPayload) && empty($qrisImageUrl)) {
                $manualGw = PaymentGateway::query()->where('provider', 'manual_qris')->first();
                if ($manualGw && $this->gateways->adapter('manual_qris')->isConfigured($manualGw)) {
                    $static = (string) ($manualGw->getCredentials()['static_qris_payload'] ?? '');
                    if ($static !== '') {
                        $qrisPayload = ManualQrisGatewayAdapter::buildDynamicQris($static, (int) $invoice->amount_idr);
                        $provider = 'manual_qris';
                        $invoice->forceFill(['payment_gateway' => 'manual_qris', 'qris_payload' => $qrisPayload])->save();
                    }
                }
            }

            Cache::put("telegram:family_invoice_chat:{$invoice->id}", $user->telegram_chat_id, now()->addDays(2));

            $isMeldaPay = $provider === 'meldapay';
            $isManual = $provider === 'manual_qris' || empty($session['success']);
            $totalPayable = $invoice->effectiveTotalPayableIdr();
            $buyerFee = $invoice->buyerFeeIdr();
            $expiryLine = $invoice->payment_expires_at
                ? '• Batas Bayar: <b>'.Formatters::jakartaTime($invoice->payment_expires_at, 'H:i')."</b>\n"
                : '';

            $priceBlock = $isMeldaPay
                ? '• Tagihan: <b>'.Formatters::rupiah($invoice->amount_idr)."</b>\n"
                    .($buyerFee > 0 ? '• Biaya Admin: <b>'.Formatters::rupiah($buyerFee)."</b>\n" : '')
                    .'• Total Bayar: <b>'.Formatters::rupiah($totalPayable)."</b>\n"
                : '• Total Bayar: <b>'.Formatters::rupiah($totalPayable)."</b>\n";

            $caption = "💳 <b>Tagihan Bulanan TRINET</b>\n\n"
                .'• Keluarga: <b>'.e($member->family_name)."</b>\n"
                ."• No. Invoice: <code>{$invoice->invoice_number}</code>\n"
                ."• Periode: <b>{$invoice->billing_period}</b>\n"
                .$priceBlock
                .'• Jatuh Tempo: <b>'.($invoice->due_date?->format('d M Y') ?? '-')."</b>\n"
                .$expiryLine."\n"
                .($isManual
                    ? 'Scan QRIS di atas dengan nominal pas, lalu klik <b>📸 Kirim Bukti Pembayaran</b>.'
                    : 'Scan QRIS di atas melalui e-wallet / m-banking. Pembayaran dicek otomatis — akun langsung aktif & kwitansi dikirim setelah lunas.');

            $buttons = [
                [['text' => '🔄 Cek Status Pembayaran', 'callback_data' => "fam:inv_chk:{$invoice->id}"]],
            ];
            if (! $isMeldaPay && ! $isManual && ! empty($session['payment_url']) && str_starts_with((string) $session['payment_url'], 'http')) {
                $buttons[] = [['text' => '🌐 Buka Halaman Pembayaran', 'url' => $session['payment_url']]];
            }
            if ($isManual) {
                $buttons[] = [['text' => '📸 Kirim Bukti Pembayaran', 'callback_data' => "fam:inv_proof:{$invoice->id}"]];
            }
            $buttons[] = [['text' => '⬅️ Kembali ke Portal', 'callback_data' => 'fam:portal']];

            if ($this->qrImage->isValidQrisPayload($qrisPayload)) {
                $png = $this->qrImage->renderPng((string) $qrisPayload, $invoice->invoice_number, $totalPayable, 'TRINET TAGIHAN', $user->telegram_chat_id);
                $this->api->sendPhotoBinary($user->telegram_chat_id, $png, "tagihan-{$invoice->invoice_number}.png", $caption, ['inline_keyboard' => $buttons]);
            } elseif ($isMeldaPay && ! empty($qrisImageUrl)) {
                $this->logQrFallback($user->telegram_chat_id, $invoice->invoice_number, 'qr_string MeldaPay kosong/tidak valid, menggunakan qris_image resmi MeldaPay.');
                $downloaded = $this->downloadImageBytes((string) $qrisImageUrl);
                if ($downloaded !== null) {
                    $this->api->sendPhotoBinary($user->telegram_chat_id, $downloaded, "tagihan-{$invoice->invoice_number}.png", $caption, ['inline_keyboard' => $buttons]);
                } else {
                    $this->api->sendPhotoByIdOrUrl($user->telegram_chat_id, (string) $qrisImageUrl, $caption, ['inline_keyboard' => $buttons]);
                }
            } elseif ($isManual && ! empty($qrisImageUrl)) {
                $this->api->sendPhotoByIdOrUrl($user->telegram_chat_id, (string) $qrisImageUrl, $caption, ['inline_keyboard' => $buttons]);
            } elseif ($isManual) {
                $this->api->sendMessage($user->telegram_chat_id, $caption."\n\nℹ️ <i>Pembayaran transfer manual juga dapat dikonfirmasi langsung dengan tombol Kirim Bukti Pembayaran.</i>", ['inline_keyboard' => $buttons]);
            } else {
                $this->logQrFallback($user->telegram_chat_id, $invoice->invoice_number, 'Payload QRIS EMVCo tidak valid/kosong (harus diawali 000201 & >= 60 karakter).');
                $this->api->sendMessage($user->telegram_chat_id, "⚠️ Maaf, gambar QRIS untuk tagihan <code>{$invoice->invoice_number}</code> belum tersedia. Silakan coba kembali atau hubungi Admin.", ['inline_keyboard' => $buttons]);
            }
        } catch (Throwable $e) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Gagal memproses pembayaran: '.e($e->getMessage()));
        }
    }

    public function handleProofUpload(TelegramUser $user, ?string $photoFileId, ?string $documentFileId): void
    {
        $invId = (int) ($user->state_payload['invoice_id'] ?? 0);
        $invoice = FamilyInvoice::query()->with('member')->find($invId);
        $user->clearState();

        if (! $invoice || ! $invoice->member) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Tagihan tidak ditemukan.');

            return;
        }

        Cache::put("telegram:family_invoice_chat:{$invoice->id}", $user->telegram_chat_id, now()->addDays(2));

        $this->api->sendMessage(
            $user->telegram_chat_id,
            "✅ <b>Bukti Transfer Tagihan Diterima!</b>\n\nBukti untuk <code>{$invoice->invoice_number}</code> telah diteruskan ke Admin TRINET. Kwitansi lunas akan dikirim otomatis setelah dikonfirmasi.",
            ['inline_keyboard' => [
                [['text' => '🔄 Cek Status Tagihan', 'callback_data' => "fam:inv_chk:{$invoice->id}"]],
                [['text' => '🏠 Portal Member', 'callback_data' => 'fam:portal']],
            ]]
        );

        $member = $invoice->member;
        $adminCaption = "📸 <b>BUKTI TAGIHAN KELUARGA MASUK</b>\n\n"
            .'• Keluarga: <b>'.e($member->family_name)."</b> (<code>{$member->access_code}</code>)\n"
            ."• Invoice: <code>{$invoice->invoice_number}</code> ({$invoice->billing_period})\n"
            .'• Nominal: <b>'.Formatters::rupiah($invoice->amount_idr).'</b>';

        $adminMarkup = ['inline_keyboard' => [
            [['text' => '✅ Tandai Lunas & Aktifkan', 'callback_data' => "adm:inv_approve:{$invoice->id}:qris"]],
            [['text' => '❌ Tolak Bukti', 'callback_data' => "adm:inv_reject:{$invoice->id}"]],
        ]];

        foreach ($this->config->adminChatIds() as $adminChatId) {
            if ($photoFileId) {
                $this->api->sendPhotoByIdOrUrl($adminChatId, $photoFileId, $adminCaption, $adminMarkup);
            } elseif ($documentFileId) {
                $this->api->sendDocumentById($adminChatId, $documentFileId, $adminCaption, $adminMarkup);
            } else {
                $this->api->sendMessage($adminChatId, $adminCaption, $adminMarkup);
            }
        }
    }

    public function checkInvoiceStatus(TelegramUser $user, int $invoiceId): void
    {
        $invoice = FamilyInvoice::query()->with('member')->where('family_member_id', $user->family_member_id)->find($invoiceId);
        if (! $invoice) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Tagihan tidak ditemukan.');

            return;
        }

        $sync = $this->billing->syncPaymentStatus($invoice);
        $invoice = $sync['invoice'];

        if ($sync['status'] === 'paid' || $invoice->status === 'paid') {
            $this->sendPaidReceipt($invoice, $user->telegram_chat_id);

            return;
        }

        $isMeldaPay = $invoice->payment_gateway === 'meldapay';
        $buttons = [
            [['text' => '🔄 Cek Status Pembayaran', 'callback_data' => "fam:inv_chk:{$invoice->id}"]],
        ];
        if (! $isMeldaPay) {
            $buttons[] = [['text' => '📸 Kirim Bukti Pembayaran', 'callback_data' => "fam:inv_proof:{$invoice->id}"]];
        }
        $buttons[] = [['text' => '🏠 Portal Member', 'callback_data' => 'fam:portal']];

        $this->api->sendMessage(
            $user->telegram_chat_id,
            "ℹ️ Tagihan <code>{$invoice->invoice_number}</code> saat ini berstatus <b>".strtoupper($invoice->status).'</b> ('.Formatters::rupiah($invoice->effectiveTotalPayableIdr()).").\n<i>".e($sync['message']).'</i>',
            ['inline_keyboard' => $buttons]
        );
    }

    public function showInvoiceHistory(TelegramUser $user, ?int $messageId = null): void
    {
        $member = $user->familyMember;
        if (! $member) {
            $this->startLinkFlow($user, $messageId);

            return;
        }

        $invoices = FamilyInvoice::query()
            ->where('family_member_id', $member->id)
            ->latest('id')
            ->limit(6)
            ->get();

        $lines = ["🧾 <b>Riwayat 6 Tagihan Terakhir — ".e($member->family_name)."</b>\n"];
        if ($invoices->isEmpty()) {
            $lines[] = '<i>Belum ada tagihan tercatat.</i>';
        } else {
            foreach ($invoices as $inv) {
                $icon = $inv->status === 'paid' ? '✅' : ($inv->status === 'overdue' ? '🔴' : '⏳');
                $lines[] = "{$icon} <code>{$inv->invoice_number}</code> ({$inv->billing_period})\n   ".Formatters::rupiah($inv->amount_idr).' · <b>'.strtoupper($inv->status).'</b>';
            }
        }

        $markup = ['inline_keyboard' => [
            [['text' => '💳 Bayar Tagihan', 'callback_data' => 'fam:pay_now']],
            [['text' => '⬅️ Kembali ke Portal', 'callback_data' => 'fam:portal']],
        ]];

        if ($messageId) {
            $this->api->editMessageText($user->telegram_chat_id, $messageId, implode("\n", $lines), $markup);
        } else {
            $this->api->sendMessage($user->telegram_chat_id, implode("\n", $lines), $markup);
        }
    }

    /**
     * Automatically send a Paid Receipt to linked Telegram user(s) when a FamilyInvoice is marked paid.
     */
    public function sendPaidReceipt(FamilyInvoice $invoice, ?string $explicitChatId = null): void
    {
        $invoice->loadMissing('member');
        $member = $invoice->member;
        if (! $member) {
            return;
        }

        $chatIds = collect([$explicitChatId, Cache::get("telegram:family_invoice_chat:{$invoice->id}")])
            ->merge(
                TelegramUser::query()
                    ->where('family_member_id', $member->id)
                    ->where('notifications_enabled', true)
                    ->pluck('telegram_chat_id')
            )
            ->filter()
            ->unique()
            ->values();

        if ($chatIds->isEmpty()) {
            return;
        }

        $text = "✅ <b>KWITANSI PEMBAYARAN LUNAS — TRINET</b>\n\n"
            .'• Keluarga: <b>'.e($member->family_name)."</b> (<code>{$member->access_code}</code>)\n"
            ."• No. Invoice: <code>{$invoice->invoice_number}</code>\n"
            ."• Periode: <b>{$invoice->billing_period}</b>\n"
            .'• Nominal: <b>'.Formatters::rupiah($invoice->amount_idr)."</b>\n"
            .'• Metode: <b>'.strtoupper((string) ($invoice->payment_method ?: 'QRIS'))."</b>\n"
            .'• Jatuh Tempo Berikutnya: <b>'.($member->next_due_date?->format('d M Y') ?? '-')."</b>\n\n"
            ."Terima kasih! Layanan internet keluarga Anda aktif normal (".Formatters::mbpsNumber($member->effectiveDownloadMbps()).' Mbps).';

        $markup = ['inline_keyboard' => [[['text' => '🏠 Lihat Status Koneksi', 'callback_data' => 'fam:portal']]]];

        foreach ($chatIds as $cid) {
            $this->api->sendMessage((string) $cid, $text, $markup);
        }
    }

    /**
     * Send automatic Admin Telegram alert when a FamilyInvoice is auto-settled via MeldaPay.
     */
    public function notifyAdminsMeldaPayPaid(FamilyInvoice $invoice): void
    {
        if (! $this->config->isAdminAlertsEnabled() || ! $this->config->hasBotToken()) {
            return;
        }

        $invoice->loadMissing('member');
        $member = $invoice->member;
        $amount = (int) $invoice->amount_idr;
        $fee = (int) $invoice->fee_idr;
        $total = $invoice->effectiveTotalPayableIdr();
        $net = $invoice->net_amount_idr !== null ? (int) $invoice->net_amount_idr : max(0, $total - $fee);

        $msg = "✅ <b>Tagihan Keluarga Lunas Otomatis (MeldaPay)</b>\n\n"
            .'• Keluarga: <b>'.e($member?->family_name ?? '-').'</b> (<code>'.e($member?->access_code ?? '-')."</code>)\n"
            ."• Invoice: <code>{$invoice->invoice_number}</code> ({$invoice->billing_period})\n"
            .'• Ref MeldaPay: <code>'.e((string) ($invoice->gateway_reference ?? '-'))."</code>\n"
            .'• Nominal: <b>'.Formatters::rupiah($amount)."</b>\n"
            .'• Biaya Admin: <b>'.Formatters::rupiah($fee)."</b>\n"
            .'• Total Dibayar: <b>'.Formatters::rupiah($total)."</b>\n"
            .'• Bersih Masuk (Net): <b>'.Formatters::rupiah($net)."</b>\n"
            .'• Jatuh Tempo Berikutnya: <b>'.($member?->next_due_date?->format('d M Y') ?? '-').'</b>';

        foreach ($this->config->adminChatIds() as $adminId) {
            $this->api->sendMessage($adminId, $msg);
        }
    }

    /**
     * Automated scheduler reminder to linked Telegram family members (H-3, H-0, grace_period, isolated).
     */
    public function sendDueReminder(FamilyMember $member, string $stage): void
    {
        if (! $this->config->isMemberRemindersEnabled() || ! $this->config->hasBotToken()) {
            return;
        }

        $chatIds = TelegramUser::query()
            ->where('family_member_id', $member->id)
            ->where('notifications_enabled', true)
            ->pluck('telegram_chat_id');

        if ($chatIds->isEmpty()) {
            return;
        }

        $dueStr = $member->next_due_date?->format('d M Y') ?? '-';
        $amtStr = Formatters::rupiah($member->monthly_price_idr);

        $headline = match ($stage) {
            'isolated' => '🔴 <b>Pemberitahuan Soft-Isolir (1 Mbps)</b>',
            'grace_period' => '🟡 <b>Masa Tenggang Tagihan TRINET</b>',
            'due_today' => '⏰ <b>Hari Ini Jatuh Tempo Tagihan TRINET</b>',
            default => '📅 <b>Pengingat Jatuh Tempo Tagihan TRINET</b>',
        };

        $text = "{$headline}\n\n"
            .'Halo <b>'.e($member->family_name)."</b>,\n"
            ."• Kode Akses: <code>{$member->access_code}</code>\n"
            ."• Nominal Bulanan: <b>{$amtStr}</b>\n"
            ."• Jatuh Tempo: <b>{$dueStr}</b>\n\n"
            ."Klik tombol di bawah untuk membayar cepat via QRIS langsung di Telegram:";

        $markup = ['inline_keyboard' => [
            [['text' => '💳 Bayar via QRIS Sekarang', 'callback_data' => 'fam:pay_now']],
            [['text' => '🏠 Cek Portal Member', 'callback_data' => 'fam:portal']],
        ]];

        foreach ($chatIds as $cid) {
            $this->api->sendMessage((string) $cid, $text, $markup);
        }
    }

    protected function downloadImageBytes(string $url): ?string
    {
        try {
            $resp = Http::timeout(10)->get($url);
            if ($resp->successful() && strlen($resp->body()) > 100) {
                return $resp->body();
            }
        } catch (Throwable) {
        }

        return null;
    }

    protected function logQrFallback(string $chatId, string $invoiceNumber, string $message): void
    {
        try {
            TelegramLog::query()->create([
                'direction' => 'outbound',
                'telegram_chat_id' => $chatId,
                'event_type' => 'qris_invalid_payload',
                'command_or_action' => $invoiceNumber,
                'payload_summary' => ['invoice_number' => $invoiceNumber],
                'status' => 'failed',
                'error_message' => $message,
                'created_at' => now()->utc(),
            ]);
        } catch (Throwable) {
        }
    }

    protected function resolveLiveConnectionLine(FamilyMember $member): string
    {
        $router = $member->router ?? $this->routers->primaryRouter();
        if (! $router) {
            return 'Router belum terhubung';
        }

        $provider = $this->routers->forRouter($router);

        if ($member->connection_mode === 'pppoe') {
            $activePpp = collect($provider->getPppActiveConnections($router))
                ->first(fn ($c) => strcasecmp((string) ($c['name'] ?? ''), $member->access_code) === 0);

            if ($activePpp) {
                $ip = e((string) ($activePpp['address'] ?? '-'));
                $up = e((string) ($activePpp['uptime'] ?? '0s'));

                return "🟢 PPPoE Online (IP <code>{$ip}</code> · Uptime {$up})";
            }

            return '⚪ PPPoE Offline';
        }

        $activeCount = collect($provider->getHotspotActiveUsers($router))
            ->filter(fn ($u) => strcasecmp((string) ($u['user'] ?? $u['username'] ?? ''), $member->access_code) === 0)
            ->count();

        return "📶 Hotspot Aktif: <b>{$activeCount} / {$member->max_devices} perangkat</b>";
    }
}
