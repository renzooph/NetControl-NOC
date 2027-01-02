<?php

namespace App\Services\Telegram\Handlers;

use App\Models\SystemSetting;
use App\Models\TelegramLog;
use App\Models\TelegramUser;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\QrisCheckoutService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Telegram\TelegramApiClient;
use App\Services\Telegram\TelegramConfigService;
use App\Services\Telegram\TelegramQrImageService;
use App\Support\Formatters;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class CustomerVoucherHandler
{
    public function __construct(
        protected TelegramApiClient $api,
        protected TelegramConfigService $config,
        protected TelegramQrImageService $qrImage,
        protected QrisCheckoutService $checkout,
        protected PaymentGatewayManager $gateways,
        protected RouterProviderManager $routers,
    ) {}

    public function showMainMenu(TelegramUser $user, ?int $editMessageId = null): void
    {
        $user->clearState();
        $brand = (string) SystemSetting::getValue('brand.name', 'TRINET');
        $name = e($user->full_name ?: 'Pelanggan');

        $text = "👋 Halo <b>{$name}</b>!\n"
            ."Selamat datang di Bot Resmi <b>{$brand}</b> (<code>trinet.web.id</code>).\n\n"
            ."Pilih layanan yang Anda butuhkan di bawah ini:";

        $rows = [];
        if ($this->config->isVoucherEnabled()) {
            $rows[] = [['text' => '🎫 Beli Voucher WiFi', 'callback_data' => 'cust:buy']];
            $rows[] = [['text' => '🔍 Cek Pesanan / Ambil Voucher', 'callback_data' => 'cust:lookup']];
        }
        if ($this->config->isMemberEnabled()) {
            $rows[] = [['text' => '🏠 Portal Member Keluarga', 'callback_data' => 'fam:portal']];
        }
        $rows[] = [['text' => '🌐 Buka Web Store (Mini App)', 'web_app' => ['url' => $this->config->webAppVoucherUrl()]]];
        $rows[] = [['text' => '💬 Hubungi Admin', 'callback_data' => 'cust:support']];

        if ($this->config->isAdminChatId($user->telegram_chat_id)) {
            $rows[] = [['text' => '🛠️ Dashboard Admin NOC', 'callback_data' => 'adm:menu']];
        }

        $markup = ['inline_keyboard' => $rows];

        if ($editMessageId) {
            $this->api->editMessageText($user->telegram_chat_id, $editMessageId, $text, $markup);
        } else {
            $this->api->sendMessage($user->telegram_chat_id, $text, $markup);
        }
    }

    public function handleCallback(TelegramUser $user, string $data, ?int $messageId = null): void
    {
        if ($data === 'cust:menu') {
            $this->showMainMenu($user, $messageId);

            return;
        }

        if ($data === 'cust:support') {
            $wa = preg_replace('/\D+/', '', (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890'));
            $email = e((string) SystemSetting::getValue('brand.support_email', 'support@trinet.web.id'));
            $addr = e((string) SystemSetting::getValue('brand.address', 'TRINET Network'));

            $text = "💬 <b>Bantuan & Layanan Pelanggan TRINET</b>\n\n"
                ."• WhatsApp: <code>+{$wa}</code>\n"
                ."• Email: <code>{$email}</code>\n"
                ."• Alamat: {$addr}";

            $markup = ['inline_keyboard' => [
                [['text' => '📱 Chat WhatsApp Admin', 'url' => "https://wa.me/{$wa}"]],
                [['text' => '⬅️ Kembali ke Menu', 'callback_data' => 'cust:menu']],
            ]];
            $this->sendOrEdit($user->telegram_chat_id, $messageId, $text, $markup);

            return;
        }

        if ($data === 'cust:buy') {
            if (! $this->config->isVoucherEnabled()) {
                $this->api->sendMessage($user->telegram_chat_id, '⚠️ Pembelian voucher via Telegram sementara sedang dinonaktifkan.');

                return;
            }
            $this->showCategoryMenu($user, $messageId);

            return;
        }

        if (str_starts_with($data, 'cust:cat:')) {
            $cat = substr($data, strlen('cust:cat:'));
            $this->showPackagesByCategory($user, $cat, $messageId);

            return;
        }

        if (str_starts_with($data, 'cust:pkg:')) {
            $pkgId = (int) substr($data, strlen('cust:pkg:'));
            $this->showQuantityPicker($user, $pkgId, $messageId);

            return;
        }

        if (str_starts_with($data, 'cust:qty:')) {
            $parts = explode(':', $data);
            $pkgId = (int) ($parts[2] ?? 0);
            $qty = max(1, min(10, (int) ($parts[3] ?? 1)));
            $this->createAndSendVoucherOrder($user, $pkgId, $qty);

            return;
        }

        if (str_starts_with($data, 'cust:ord_chk:')) {
            $orderId = (int) substr($data, strlen('cust:ord_chk:'));
            $this->checkOrderStatus($user, $orderId);

            return;
        }

        if (str_starts_with($data, 'cust:ord_proof:')) {
            $orderId = (int) substr($data, strlen('cust:ord_proof:'));
            $order = VoucherOrder::query()->find($orderId);
            if (! $order || $order->payment_status !== 'pending') {
                $this->api->sendMessage($user->telegram_chat_id, 'ℹ️ Pesanan ini tidak lagi berstatus menunggu pembayaran.');

                return;
            }
            $user->setState('awaiting_voucher_proof', ['order_id' => $order->id, 'order_code' => $order->order_code]);
            $this->api->sendMessage(
                $user->telegram_chat_id,
                "📸 <b>Kirim Bukti Pembayaran</b>\n\nSilakan kirim <b>foto atau dokumen</b> struk transfer QRIS untuk Order <code>{$order->order_code}</code> (<b>".Formatters::rupiah($order->amount_idr)."</b>) di chat ini.",
                ['inline_keyboard' => [[['text' => '❌ Batal Kirim Bukti', 'callback_data' => 'cust:menu']]]]
            );

            return;
        }

        if (str_starts_with($data, 'cust:ord_cancel:')) {
            $orderId = (int) substr($data, strlen('cust:ord_cancel:'));
            $order = VoucherOrder::query()->find($orderId);
            if ($order && $order->payment_status === 'pending') {
                $order->forceFill(['payment_status' => 'cancelled'])->save();
                $this->api->sendMessage($user->telegram_chat_id, "❌ Pesanan <code>{$order->order_code}</code> telah dibatalkan.", ['inline_keyboard' => [[['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']]]]);
            } else {
                $this->api->sendMessage($user->telegram_chat_id, 'ℹ️ Pesanan tidak dapat dibatalkan karena sudah diproses.');
            }

            return;
        }

        if ($data === 'cust:lookup') {
            $this->startOrderLookup($user);
        }
    }

    public function showCategoryMenu(TelegramUser $user, ?int $messageId = null): void
    {
        $text = "🎫 <b>Beli Voucher WiFi TRINET</b>\n\nPilih kategori durasi voucher:";
        $markup = ['inline_keyboard' => [
            [
                ['text' => '📋 Semua Paket', 'callback_data' => 'cust:cat:all'],
                ['text' => '⚡ Harian', 'callback_data' => 'cust:cat:daily'],
            ],
            [
                ['text' => '📅 Mingguan', 'callback_data' => 'cust:cat:weekly'],
                ['text' => '🗓️ Bulanan', 'callback_data' => 'cust:cat:monthly'],
            ],
            [['text' => '⬅️ Kembali ke Menu', 'callback_data' => 'cust:menu']],
        ]];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, $text, $markup);
    }

    public function showPackagesByCategory(TelegramUser $user, string $category, ?int $messageId = null): void
    {
        $profiles = VoucherProfile::query()
            ->where('is_active', true)
            ->where('is_archived', false)
            ->where('is_public_qris', true)
            ->orderBy('price_idr')
            ->get()
            ->filter(function (VoucherProfile $p) use ($category) {
                if ($category === 'all') {
                    return true;
                }
                $secs = (int) ($p->validity_seconds ?? $p->uptime_limit_seconds ?? 0);

                return match ($category) {
                    'daily' => $secs <= 86400 * 2,
                    'weekly' => $secs > 86400 * 2 && $secs <= 86400 * 10,
                    'monthly' => $secs > 86400 * 10,
                    default => true,
                };
            })->values();

        if ($profiles->isEmpty()) {
            $this->sendOrEdit($user->telegram_chat_id, $messageId, 'ℹ️ Belum ada paket voucher pada kategori ini.', ['inline_keyboard' => [[['text' => '⬅️ Pilih Kategori Lain', 'callback_data' => 'cust:buy']]]]);

            return;
        }

        $rows = [];
        $lines = ["🎫 <b>Pilih Paket Voucher</b>\n"];
        foreach ($profiles as $p) {
            $dur = Formatters::duration($p->validity_seconds ?? $p->uptime_limit_seconds);
            $price = Formatters::rupiah($p->price_idr);
            $lines[] = "• <b>".e($p->name)."</b> — {$p->speedLabel()} ({$dur}) · <b>{$price}</b>";
            $rows[] = [[
                'text' => "{$p->name} ({$dur}) — {$price}",
                'callback_data' => "cust:pkg:{$p->id}",
            ]];
        }
        $rows[] = [['text' => '⬅️ Kembali ke Kategori', 'callback_data' => 'cust:buy']];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, implode("\n", $lines), ['inline_keyboard' => $rows]);
    }

    public function showQuantityPicker(TelegramUser $user, int $profileId, ?int $messageId = null): void
    {
        $profile = VoucherProfile::query()->where('is_active', true)->find($profileId);
        if (! $profile) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Paket voucher tidak ditemukan.');

            return;
        }

        $dur = Formatters::duration($profile->validity_seconds ?? $profile->uptime_limit_seconds);
        $text = "📦 <b>Konfirmasi Paket</b>\n\n"
            ."• Paket: <b>".e($profile->name)."</b>\n"
            ."• Kecepatan: <b>{$profile->speedLabel()}</b>\n"
            ."• Masa Aktif: <b>{$dur}</b>\n"
            ."• Harga Satuan: <b>".Formatters::rupiah($profile->price_idr)."</b>\n\n"
            ."Pilih jumlah voucher yang ingin dibeli:";

        $markup = ['inline_keyboard' => [
            [
                ['text' => '1x ('.Formatters::rupiah($profile->price_idr).')', 'callback_data' => "cust:qty:{$profile->id}:1"],
                ['text' => '2x ('.Formatters::rupiah($profile->price_idr * 2).')', 'callback_data' => "cust:qty:{$profile->id}:2"],
            ],
            [
                ['text' => '3x ('.Formatters::rupiah($profile->price_idr * 3).')', 'callback_data' => "cust:qty:{$profile->id}:3"],
                ['text' => '5x ('.Formatters::rupiah($profile->price_idr * 5).')', 'callback_data' => "cust:qty:{$profile->id}:5"],
            ],
            [['text' => '⬅️ Pilih Paket Lain', 'callback_data' => 'cust:cat:all']],
        ]];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, $text, $markup);
    }

    public function createAndSendVoucherOrder(TelegramUser $user, int $profileId, int $qty): void
    {
        $profile = VoucherProfile::query()->where('is_active', true)->find($profileId);
        if (! $profile) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Paket voucher tidak tersedia.');

            return;
        }

        try {
            $result = $this->checkout->createOrder(
                profile: $profile,
                quantity: $qty,
                customerWhatsapp: $user->phone_wa,
                idempotencyKey: 'tg-'.$user->telegram_chat_id.'-'.Str::uuid()->toString(),
            );

            /** @var VoucherOrder $order */
            $order = $result['order'];
            $pin = $result['lookup_pin'];

            // Map order -> telegram_chat_id for automatic voucher delivery once paid/approved
            Cache::put("telegram:order_buyer:{$order->order_code}", $user->telegram_chat_id, now()->addHours(24));

            $provider = $order->providerKey();
            $isManual = $provider === 'manual_qris';
            $isMeldaPay = $provider === 'meldapay';
            $totalPayable = $order->effectiveTotalPayableIdr();
            $buyerFee = $order->buyerFeeIdr();
            $expiryWib = Formatters::jakartaTime($order->expires_at, 'H:i');

            $priceBlock = $isMeldaPay
                ? '• Harga: <b>'.Formatters::rupiah($order->amount_idr)."</b>\n"
                    .($buyerFee > 0 ? '• Biaya Admin: <b>'.Formatters::rupiah($buyerFee)."</b>\n" : '')
                    .'• Total Bayar: <b>'.Formatters::rupiah($totalPayable)."</b>\n"
                : '• Total Bayar: <b>'.Formatters::rupiah($totalPayable)."</b>\n";

            $caption = "🧾 <b>Invoice QRIS TRINET</b>\n\n"
                ."• Order ID: <code>{$order->order_code}</code>\n"
                ."• PIN Cek Pesanan: <code>{$pin}</code>\n"
                ."• Paket: <b>".e($profile->name)."</b> × {$qty}\n"
                .$priceBlock
                ."• Batas Bayar: <b>{$expiryWib}</b>\n\n"
                .($isManual
                    ? 'Silakan scan QRIS di atas dengan nominal pas, lalu tekan <b>📸 Kirim Bukti Pembayaran</b>.'
                    : 'Scan QRIS di atas melalui e-wallet / m-banking. Pembayaran dicek otomatis dan kode voucher langsung dikirim begitu lunas.');

            $buttons = [
                [['text' => '🔄 Cek Status Pembayaran', 'callback_data' => "cust:ord_chk:{$order->id}"]],
            ];
            if ($isManual) {
                $buttons[] = [['text' => '📸 Kirim Bukti Pembayaran', 'callback_data' => "cust:ord_proof:{$order->id}"]];
            }
            $buttons[] = [['text' => '❌ Batalkan Pesanan', 'callback_data' => "cust:ord_cancel:{$order->id}"]];
            $markup = ['inline_keyboard' => $buttons];

            if ($this->qrImage->isValidQrisPayload($order->qris_payload)) {
                $png = $this->qrImage->renderPng((string) $order->qris_payload, $order->order_code, $totalPayable, 'TRINET QRIS', $user->telegram_chat_id);
                $this->api->sendPhotoBinary($user->telegram_chat_id, $png, "qris-{$order->order_code}.png", $caption, $markup);
            } elseif ($isMeldaPay && ! empty($order->qris_image_url)) {
                $this->logQrFallback($user->telegram_chat_id, $order->order_code, 'qr_string MeldaPay kosong/tidak valid, menggunakan qris_image resmi MeldaPay.');
                $downloaded = $this->downloadImageBytes((string) $order->qris_image_url);
                if ($downloaded !== null) {
                    $this->api->sendPhotoBinary($user->telegram_chat_id, $downloaded, "qris-{$order->order_code}.png", $caption, $markup);
                } else {
                    $this->api->sendPhotoByIdOrUrl($user->telegram_chat_id, (string) $order->qris_image_url, $caption, $markup);
                }
            } elseif ($isManual && ! empty($order->qris_image_url)) {
                $this->api->sendPhotoByIdOrUrl($user->telegram_chat_id, (string) $order->qris_image_url, $caption, $markup);
            } else {
                // Strictly forbid encoding order_code or short strings into a fake QR
                $this->logQrFallback($user->telegram_chat_id, $order->order_code, 'Payload QRIS EMVCo tidak valid/kosong (harus diawali 000201 & >= 60 karakter).');
                $this->api->sendMessage(
                    $user->telegram_chat_id,
                    "⚠️ Maaf, gambar QRIS untuk Order <code>{$order->order_code}</code> gagal dibuat karena data QRIS belum valid. Silakan coba beberapa saat lagi atau hubungi Admin.",
                    ['inline_keyboard' => [
                        [['text' => '🔄 Cek Status Pembayaran', 'callback_data' => "cust:ord_chk:{$order->id}"]],
                        [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']],
                    ]]
                );
            }

            // Real-time Admin alert for new voucher order
            $this->notifyAdminsNewOrder($order, $user);
        } catch (Throwable $e) {
            $wa = preg_replace('/\D+/', '', (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890'));
            $this->api->sendMessage(
                $user->telegram_chat_id,
                "⚠️ Tidak dapat membuat invoice QRIS saat ini:\n<i>".e($e->getMessage())."</i>\n\nAnda dapat menghubungi Admin via WhatsApp.",
                ['inline_keyboard' => [
                    [['text' => '💬 Chat WhatsApp Admin', 'url' => "https://wa.me/{$wa}"]],
                    [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']],
                ]]
            );
        }
    }

    public function handleProofUpload(TelegramUser $user, ?string $photoFileId, ?string $documentFileId): void
    {
        $payload = $user->state_payload ?? [];
        $orderId = (int) ($payload['order_id'] ?? 0);
        $order = VoucherOrder::query()->with('profile')->find($orderId);

        $user->clearState();

        if (! $order) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Pesanan tidak ditemukan.');

            return;
        }

        Cache::put("telegram:order_buyer:{$order->order_code}", $user->telegram_chat_id, now()->addHours(24));

        $this->api->sendMessage(
            $user->telegram_chat_id,
            "✅ <b>Bukti Pembayaran Diterima!</b>\n\nBukti transfer untuk Order <code>{$order->order_code}</code> telah diteruskan ke Admin TRINET untuk verifikasi. Kode voucher akan dikirim otomatis begitu dikonfirmasi.",
            ['inline_keyboard' => [
                [['text' => '🔄 Cek Status Pembayaran', 'callback_data' => "cust:ord_chk:{$order->id}"]],
                [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']],
            ]]
        );

        // Forward proof photo/document to all Admin Chat IDs with 1-tap approve/reject buttons
        $buyerLabel = e($user->full_name ?: ('Chat '.$user->telegram_chat_id));
        $uname = $user->telegram_username ? ' (@'.e($user->telegram_username).')' : '';
        $adminCaption = "📸 <b>BUKTI PEMBAYARAN VOUCHER MASUK</b>\n\n"
            ."• Pembeli: {$buyerLabel}{$uname}\n"
            ."• Order ID: <code>{$order->order_code}</code>\n"
            ."• Paket: <b>".e($order->profile?->name ?? '-')."</b> × {$order->quantity}\n"
            ."• Total Bayar: <b>".Formatters::rupiah($order->amount_idr)."</b>";

        $adminMarkup = ['inline_keyboard' => [
            [['text' => '✅ Konfirmasi Lunas & Kirim Voucher', 'callback_data' => "adm:ord_approve:{$order->id}"]],
            [['text' => '❌ Tolak Pembayaran', 'callback_data' => "adm:ord_reject:{$order->id}"]],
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

    public function checkOrderStatus(TelegramUser $user, int $orderId): void
    {
        $order = VoucherOrder::query()->with(['profile', 'gateway', 'items.voucher'])->find($orderId);
        if (! $order) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Pesanan tidak ditemukan.');

            return;
        }

        $sync = $this->checkout->syncPaymentStatus($order);
        $order = $sync['order'];

        if ($order->payment_status === 'paid' && $order->fulfillment_status === 'fulfilled') {
            $this->sendVoucherDeliveryMessage($user->telegram_chat_id, $order);

            return;
        }

        $statusLabel = strtoupper($order->payment_status);
        $buttons = [];
        if ($order->payment_status === 'pending') {
            $buttons[] = [['text' => '🔄 Cek Ulang', 'callback_data' => "cust:ord_chk:{$order->id}"]];
            $buttons[] = [['text' => '❌ Batalkan Pesanan', 'callback_data' => "cust:ord_cancel:{$order->id}"]];
        }
        $buttons[] = [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']];

        $this->api->sendMessage(
            $user->telegram_chat_id,
            "ℹ️ <b>Status Order <code>{$order->order_code}</code></b>\n\n"
            ."• Pembayaran: <b>{$statusLabel}</b>\n"
            ."• Fulfillment: <b>".strtoupper($order->fulfillment_status)."</b>\n"
            ."• Total Bayar: <b>".Formatters::rupiah($order->effectiveTotalPayableIdr())."</b>\n"
            .(! empty($sync['message']) ? "\n<i>".e($sync['message']).'</i>' : ''),
            ['inline_keyboard' => $buttons]
        );
    }

    public function startOrderLookup(TelegramUser $user): void
    {
        $user->setState('awaiting_lookup_order_code', []);
        $this->api->sendMessage(
            $user->telegram_chat_id,
            "🔍 <b>Cek Pesanan / Ambil Ulang Voucher</b>\n\nKetik <b>Order ID</b> Anda (contoh: <code>ORD-20270101...</code>):",
            ['inline_keyboard' => [[['text' => '❌ Batal', 'callback_data' => 'cust:menu']]]]
        );
    }

    public function handleLookupText(TelegramUser $user, string $text): void
    {
        $input = trim($text);
        if ($user->state === 'awaiting_lookup_order_code') {
            $user->setState('awaiting_lookup_pin', ['order_code' => strtoupper($input)]);
            $this->api->sendMessage(
                $user->telegram_chat_id,
                "🔐 Masukkan <b>PIN 6-digit</b> atau <b>Nomor WhatsApp</b> yang dipakai saat checkout untuk Order <code>".e(strtoupper($input)).'</code>:',
                ['inline_keyboard' => [[['text' => '❌ Batal', 'callback_data' => 'cust:menu']]]]
            );

            return;
        }

        if ($user->state === 'awaiting_lookup_pin') {
            $orderCode = (string) ($user->state_payload['order_code'] ?? '');
            $user->clearState();

            $order = $this->checkout->lookupOrder($orderCode, $input);
            if (! $order) {
                $this->api->sendMessage(
                    $user->telegram_chat_id,
                    '❌ Pesanan tidak ditemukan atau PIN/WhatsApp tidak cocok.',
                    ['inline_keyboard' => [
                        [['text' => '🔍 Coba Lagi', 'callback_data' => 'cust:lookup']],
                        [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']],
                    ]]
                );

                return;
            }

            if ($order->payment_status === 'paid' && $order->fulfillment_status === 'fulfilled') {
                $this->sendVoucherDeliveryMessage($user->telegram_chat_id, $order);
            } else {
                $this->api->sendMessage(
                    $user->telegram_chat_id,
                    "ℹ️ Order <code>{$order->order_code}</code> berstatus <b>".strtoupper($order->payment_status)."</b> / <b>".strtoupper($order->fulfillment_status).'</b>.',
                    ['inline_keyboard' => [[['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']]]]
                );
            }
        }
    }

    /**
     * Automatically deliver voucher codes to Telegram buyer once an order is fulfilled (from Telegram, Web, or Gateway Webhook).
     */
    public function notifyBuyerOrderFulfilled(VoucherOrder $order): void
    {
        $chatId = Cache::get("telegram:order_buyer:{$order->order_code}");
        if (! $chatId) {
            return;
        }

        $order->loadMissing(['profile', 'items.voucher']);
        if ($order->payment_status === 'paid' && $order->fulfillment_status === 'fulfilled') {
            $this->sendVoucherDeliveryMessage((string) $chatId, $order);
        }
    }

    public function sendVoucherDeliveryMessage(string $chatId, VoucherOrder $order): void
    {
        $order->loadMissing(['profile', 'items.voucher']);
        $ssid = e((string) SystemSetting::getValue('hotspot.wifi_ssid', 'TRINET-Hotspot'));
        $loginUrl = e((string) SystemSetting::getValue('hotspot.login_url', 'http://login.trinet.web.id/login'));
        $dur = Formatters::duration($order->profile?->validity_seconds ?? $order->profile?->uptime_limit_seconds);

        $lines = [
            "🎉 <b>Pembayaran Lunas! Voucher TRINET Aktif</b>\n",
            "• Order ID: <code>{$order->order_code}</code>",
            '• Paket: <b>'.e($order->profile?->name ?? '-')."</b> ({$dur})",
            '• Kecepatan: <b>'.($order->profile?->speedLabel() ?? '-')."</b>\n",
            '🔑 <b>Kode Voucher (ketuk untuk salin):</b>',
        ];

        foreach ($order->items as $idx => $item) {
            if (! $item->voucher) {
                continue;
            }
            $pass = $item->voucher->getPlainPassword();
            $num = $idx + 1;
            if ($pass === $item->voucher->username) {
                $lines[] = "{$num}. <code>".e($item->voucher->username).'</code>';
            } else {
                $lines[] = "{$num}. User: <code>".e($item->voucher->username).'</code> · Pass: <code>'.e($pass).'</code>';
            }
        }

        $lines[] = "\n📶 <b>Cara Login WiFi:</b>\n1. Hubungkan ke WiFi <b>{$ssid}</b>\n2. Buka <code>{$loginUrl}</code>\n3. Tempel kode voucher di atas lalu klik <b>Masuk Jaringan</b>.";

        $this->api->sendMessage($chatId, implode("\n", $lines), [
            'inline_keyboard' => [
                [['text' => '🎫 Beli Voucher Lagi', 'callback_data' => 'cust:buy']],
                [['text' => '🏠 Menu Utama', 'callback_data' => 'cust:menu']],
            ],
        ]);
    }

    /**
     * Send automatic Admin Telegram alert when a VoucherOrder is auto-settled via MeldaPay.
     */
    public function notifyAdminsMeldaPayPaid(VoucherOrder $order): void
    {
        if (! $this->config->isAdminAlertsEnabled() || ! $this->config->hasBotToken()) {
            return;
        }

        $order->loadMissing('profile');
        $amount = (int) $order->amount_idr;
        $fee = (int) $order->gateway_fee_idr;
        $total = $order->effectiveTotalPayableIdr();
        $net = $order->net_amount_idr !== null ? (int) $order->net_amount_idr : max(0, $total - $fee);

        $msg = "✅ <b>Pembayaran Voucher Lunas Otomatis (MeldaPay)</b>\n\n"
            ."• Order ID: <code>{$order->order_code}</code>\n"
            .'• Ref MeldaPay: <code>'.e((string) ($order->gateway_reference ?? '-'))."</code>\n"
            .'• Paket: <b>'.e($order->profile?->name ?? '-')."</b> × {$order->quantity}\n"
            .'• Nominal: <b>'.Formatters::rupiah($amount)."</b>\n"
            .'• Biaya Admin: <b>'.Formatters::rupiah($fee)."</b>\n"
            .'• Total Dibayar: <b>'.Formatters::rupiah($total)."</b>\n"
            .'• Bersih Masuk (Net): <b>'.Formatters::rupiah($net).'</b>';

        foreach ($this->config->adminChatIds() as $adminId) {
            $this->api->sendMessage($adminId, $msg);
        }
    }

    protected function notifyAdminsNewOrder(VoucherOrder $order, TelegramUser $buyer): void
    {
        if (! $this->config->isAdminAlertsEnabled()) {
            return;
        }

        $buyerName = e($buyer->full_name ?: ('Chat '.$buyer->telegram_chat_id));
        $msg = "🔔 <b>Order Voucher Baru (Telegram)</b>\n\n"
            ."• Pembeli: {$buyerName}\n"
            ."• Order ID: <code>{$order->order_code}</code>\n"
            ."• Paket: <b>".e($order->profile?->name ?? '-')."</b> × {$order->quantity}\n"
            ."• Nominal: <b>".Formatters::rupiah($order->amount_idr)."</b>\n"
            ."• Gateway: <code>".e($order->gateway?->provider ?? '-').'</code>';

        $markup = $order->gateway?->provider === 'manual_qris'
            ? ['inline_keyboard' => [
                [['text' => '✅ Konfirmasi Lunas & Kirim Voucher', 'callback_data' => "adm:ord_approve:{$order->id}"]],
                [['text' => '❌ Tolak / Batalkan', 'callback_data' => "adm:ord_reject:{$order->id}"]],
            ]]
            : null;

        foreach ($this->config->adminChatIds() as $adminId) {
            $this->api->sendMessage($adminId, $msg, $markup);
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
            // Fallback to URL
        }

        return null;
    }

    protected function logQrFallback(string $chatId, string $orderCode, string $message): void
    {
        try {
            TelegramLog::query()->create([
                'direction' => 'outbound',
                'telegram_chat_id' => $chatId,
                'event_type' => 'qris_invalid_payload',
                'command_or_action' => $orderCode,
                'payload_summary' => ['order_code' => $orderCode],
                'status' => 'failed',
                'error_message' => $message,
                'created_at' => now()->utc(),
            ]);
        } catch (Throwable) {
        }
    }

    protected function sendOrEdit(string $chatId, ?int $messageId, string $text, array $markup): void
    {
        if ($messageId) {
            $res = $this->api->editMessageText($chatId, $messageId, $text, $markup);
            if (! empty($res['ok'])) {
                return;
            }
        }
        $this->api->sendMessage($chatId, $text, $markup);
    }
}
