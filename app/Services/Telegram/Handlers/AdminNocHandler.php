<?php

namespace App\Services\Telegram\Handlers;

use App\Jobs\SendTelegramBroadcastJob;
use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\PaymentGateway;
use App\Models\Router;
use App\Models\RouterMetric;
use App\Models\TelegramUser;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Services\Family\FamilyBillingService;
use App\Services\Finance\FinancialReportService;
use App\Services\Payment\Clients\MeldaPayApiClient;
use App\Services\Payment\QrisCheckoutService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Telegram\TelegramApiClient;
use App\Services\Telegram\TelegramConfigService;
use App\Services\Voucher\VoucherSalesService;
use App\Support\Formatters;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class AdminNocHandler
{
    public function __construct(
        protected TelegramApiClient $api,
        protected TelegramConfigService $config,
        protected RouterProviderManager $routers,
        protected FinancialReportService $reports,
        protected QrisCheckoutService $checkout,
        protected FamilyBillingService $familyBilling,
        protected VoucherSalesService $voucherSales,
        protected CustomerVoucherHandler $customerHandler,
        protected FamilyMemberHandler $familyHandler,
    ) {}

    public function handlePairingCommand(TelegramUser $user, string $code): void
    {
        if (! $this->config->consumeAdminPairingCode($code)) {
            $this->api->sendMessage($user->telegram_chat_id, '❌ Kode pairing Admin tidak valid atau sudah kedaluwarsa (berlaku 10 menit).');

            return;
        }

        $user->forceFill(['role' => 'admin'])->save();
        $this->config->addAdminChatId($user->telegram_chat_id);

        $this->api->sendMessage(
            $user->telegram_chat_id,
            "✅ <b>Pairing Admin NOC Berhasil!</b>\nChat ID <code>{$user->telegram_chat_id}</code> kini terdaftar sebagai Admin TRINET NOC."
        );
        $this->showAdminMenu($user);
    }

    public function showAdminMenu(TelegramUser $user, ?int $messageId = null): void
    {
        if (! $this->ensureAdmin($user)) {
            return;
        }
        $user->clearState();

        $pendingOrders = VoucherOrder::query()->where('payment_status', 'pending')->count();
        $unpaidFamily = FamilyInvoice::query()->whereIn('status', ['unpaid', 'overdue'])->count();

        $text = "🛠️ <b>TRINET NOC — Admin Command Center</b>\n\n"
            ."• Antrean Order QRIS Pending: <b>{$pendingOrders}</b>\n"
            ."• Tagihan Keluarga Belum Lunas: <b>{$unpaidFamily}</b>\n\n"
            .'Pilih menu manajemen di bawah ini:';

        $markup = ['inline_keyboard' => [
            [['text' => '📊 Ringkasan NOC & Omzet', 'callback_data' => 'adm:summary']],
            [['text' => "⏳ Antrean Konfirmasi QRIS ({$pendingOrders} / {$unpaidFamily})", 'callback_data' => 'adm:queue']],
            [['text' => '🏠 Kelola Member Keluarga', 'callback_data' => 'adm:members:1']],
            [['text' => '🎟️ Kasir Cepat / Buat Voucher', 'callback_data' => 'adm:pos']],
            [['text' => '📡 Monitoring Router & User Aktif', 'callback_data' => 'adm:monitor']],
            [['text' => '📢 Broadcast Member', 'callback_data' => 'adm:broadcast']],
            [['text' => '👤 Mode Menu Pelanggan', 'callback_data' => 'cust:menu']],
        ]];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, $text, $markup);
    }

    public function handleCallback(TelegramUser $user, string $data, ?int $messageId = null): void
    {
        if (! $this->ensureAdmin($user)) {
            return;
        }

        if ($data === 'adm:menu') {
            $this->showAdminMenu($user, $messageId);

            return;
        }

        if ($data === 'adm:summary') {
            $this->showNocSummary($user, $messageId);

            return;
        }

        if ($data === 'adm:queue') {
            $this->showConfirmationQueue($user, $messageId);

            return;
        }

        if (str_starts_with($data, 'adm:ord_approve:')) {
            $orderId = (int) substr($data, strlen('adm:ord_approve:'));
            $this->approveVoucherOrder($user, $orderId);

            return;
        }

        if (str_starts_with($data, 'adm:ord_reject:')) {
            $orderId = (int) substr($data, strlen('adm:ord_reject:'));
            $this->rejectVoucherOrder($user, $orderId);

            return;
        }

        if (str_starts_with($data, 'adm:inv_approve:')) {
            $parts = explode(':', $data);
            $invId = (int) ($parts[2] ?? 0);
            $method = (string) ($parts[3] ?? 'qris');
            $this->approveFamilyInvoice($user, $invId, $method);

            return;
        }

        if (str_starts_with($data, 'adm:inv_reject:')) {
            $invId = (int) substr($data, strlen('adm:inv_reject:'));
            $this->rejectFamilyInvoice($user, $invId);

            return;
        }

        if (str_starts_with($data, 'adm:members:')) {
            $page = max(1, (int) substr($data, strlen('adm:members:')));
            $this->showMembersList($user, $page, $messageId);

            return;
        }

        if ($data === 'adm:member_search') {
            $user->setState('admin_searching_member', []);
            $this->api->sendMessage($user->telegram_chat_id, '🔎 Ketik nama keluarga atau kode akses (misal <code>KEL-BUDI</code>):');

            return;
        }

        if (str_starts_with($data, 'adm:member:')) {
            $memberId = (int) substr($data, strlen('adm:member:'));
            $this->showMemberDetail($user, $memberId, $messageId);

            return;
        }

        if (str_starts_with($data, 'adm:m_paid:')) {
            $parts = explode(':', $data);
            $memberId = (int) ($parts[2] ?? 0);
            $method = (string) ($parts[3] ?? 'cash');
            $this->markMemberPaid($user, $memberId, $method);

            return;
        }

        if (str_starts_with($data, 'adm:m_sync:')) {
            $memberId = (int) substr($data, strlen('adm:m_sync:'));
            $member = FamilyMember::query()->find($memberId);
            if ($member) {
                $res = $this->familyBilling->syncMemberToRouter($member, $this->adminActor());
                $this->api->sendMessage($user->telegram_chat_id, ($res['success'] ? '✅ ' : '❌ ').e($res['message']));
            }

            return;
        }

        if (str_starts_with($data, 'adm:m_iso:')) {
            $memberId = (int) substr($data, strlen('adm:m_iso:'));
            $member = FamilyMember::query()->find($memberId);
            if ($member) {
                $res = $this->familyBilling->isolateMember($member, $this->adminActor());
                $this->api->sendMessage($user->telegram_chat_id, "⛔ Isolir diterapkan untuk <b>".e($member->family_name).'</b>: '.e($res['message']));
            }

            return;
        }

        if (str_starts_with($data, 'adm:m_uniso:')) {
            $memberId = (int) substr($data, strlen('adm:m_uniso:'));
            $member = FamilyMember::query()->find($memberId);
            if ($member) {
                $member->forceFill(['status' => 'active', 'isolated_at' => null])->save();
                $res = $this->familyBilling->syncMemberToRouter($member, $this->adminActor());
                $this->api->sendMessage($user->telegram_chat_id, "🔓 Isolir dibuka untuk <b>".e($member->family_name).'</b>: '.e($res['message']));
            }

            return;
        }

        if (str_starts_with($data, 'adm:m_link:')) {
            $memberId = (int) substr($data, strlen('adm:m_link:'));
            $member = FamilyMember::query()->find($memberId);
            if ($member) {
                $botUsername = $this->config->botUsername();
                $webUrl = $member->directPortalUrl();
                $tgUrl = $botUsername !== '' ? "\n• Deep-Link Telegram:\n<code>{$member->telegramDeepLink($botUsername)}</code>" : '';
                $this->api->sendMessage(
                    $user->telegram_chat_id,
                    "🔗 <b>Link Portal Langsung — ".e($member->family_name)."</b>\n\n• Link Web:\n<code>{$webUrl}</code>{$tgUrl}",
                    ['inline_keyboard' => [[['text' => '⬅️ Kembali', 'callback_data' => "adm:member:{$member->id}"]]]]
                );
            }

            return;
        }

        if ($data === 'adm:pos') {
            $this->showQuickPos($user, $messageId);

            return;
        }

        if (str_starts_with($data, 'adm:pos_sell:')) {
            $profileId = (int) substr($data, strlen('adm:pos_sell:'));
            $this->quickPosSell($user, $profileId);

            return;
        }

        if ($data === 'adm:monitor') {
            $this->showRouterMonitor($user, $messageId);

            return;
        }

        if ($data === 'adm:ppp_active') {
            $this->showPppActiveList($user, $messageId);

            return;
        }

        if ($data === 'adm:hs_active') {
            $this->showHotspotActiveList($user, $messageId);

            return;
        }

        if (str_starts_with($data, 'adm:hs_kick:')) {
            $parts = explode(':', $data, 4);
            $router = Router::query()->find((int) ($parts[2] ?? 0));
            $activeId = (string) ($parts[3] ?? '');
            if ($router && $activeId !== '') {
                $res = $this->routers->forRouter($router)->kickHotspotActiveUser($router, $activeId);
                $this->api->sendMessage($user->telegram_chat_id, ($res->success ? '✅ ' : '❌ ').e($res->message));
            }

            return;
        }

        if ($data === 'adm:broadcast') {
            $user->setState('admin_awaiting_broadcast', []);
            $count = TelegramUser::query()->whereNotNull('family_member_id')->where('notifications_enabled', true)->count();
            $this->api->sendMessage(
                $user->telegram_chat_id,
                "📢 <b>Broadcast Pengumuman Member Keluarga</b>\n\nTarget saat ini: <b>{$count}</b> member tertaut Telegram.\nKetik isi pesan pengumuman yang ingin dikirim:",
                ['inline_keyboard' => [[['text' => '❌ Batal', 'callback_data' => 'adm:menu']]]]
            );

            return;
        }

        if ($data === 'adm:broadcast_confirm') {
            $msg = (string) ($user->state_payload['message'] ?? '');
            $user->clearState();
            if ($msg === '') {
                $this->api->sendMessage($user->telegram_chat_id, '⚠️ Pesan broadcast kosong.');

                return;
            }
            SendTelegramBroadcastJob::dispatch($msg, $user->telegram_chat_id);
            $this->api->sendMessage($user->telegram_chat_id, '🚀 Broadcast dimasukkan ke antrean pengiriman (Queue). Laporan hasil akan dikirim setelah selesai.', ['inline_keyboard' => [[['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']]]]);

            return;
        }

        if ($data === 'adm:broadcast_cancel') {
            $user->clearState();
            $this->showAdminMenu($user, $messageId);
        }
    }

    public function handleAdminText(TelegramUser $user, string $text): void
    {
        if (! $this->ensureAdmin($user)) {
            return;
        }

        if ($user->state === 'admin_searching_member') {
            $q = trim($text);
            $user->clearState();
            $matches = FamilyMember::query()
                ->where(fn ($w) => $w->where('family_name', 'like', "%{$q}%")->orWhere('access_code', 'like', "%{$q}%")->orWhere('phone_wa', 'like', "%{$q}%"))
                ->limit(10)
                ->get();

            if ($matches->isEmpty()) {
                $this->api->sendMessage($user->telegram_chat_id, 'ℹ️ Tidak ditemukan member keluarga dengan kata kunci <code>'.e($q).'</code>.', ['inline_keyboard' => [[['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']]]]);

                return;
            }

            $rows = $matches->map(fn (FamilyMember $m) => [[
                'text' => "{$m->family_name} ({$m->access_code}) — ".strtoupper($m->status),
                'callback_data' => "adm:member:{$m->id}",
            ]])->all();
            $rows[] = [['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']];

            $this->api->sendMessage($user->telegram_chat_id, '🔎 Hasil pencarian <b>'.e($q).'</b>:', ['inline_keyboard' => $rows]);

            return;
        }

        if ($user->state === 'admin_awaiting_broadcast') {
            $clean = trim($text);
            $count = TelegramUser::query()->whereNotNull('family_member_id')->where('notifications_enabled', true)->count();
            $user->setState('admin_confirm_broadcast', ['message' => $clean]);

            $this->api->sendMessage(
                $user->telegram_chat_id,
                "📢 <b>Konfirmasi Broadcast ke {$count} Member</b>\n\n"
                ."Pratinjau pesan:\n"
                ."━━━━━━━━━━━━━━\n"
                .e($clean)
                ."\n━━━━━━━━━━━━━━\n\nLanjutkan kirim sekarang?",
                ['inline_keyboard' => [
                    [['text' => "✅ Kirim Sekarang ({$count} Member)", 'callback_data' => 'adm:broadcast_confirm']],
                    [['text' => '❌ Batal', 'callback_data' => 'adm:broadcast_cancel']],
                ]]
            );
        }
    }

    protected function showNocSummary(TelegramUser $user, ?int $messageId = null): void
    {
        $router = $this->routers->primaryRouter();
        $provider = $router ? $this->routers->forRouter($router) : null;
        $metric = $router ? RouterMetric::query()->where('router_id', $router->id)->latest('sampled_at')->first() : null;

        $pppCount = ($router && $provider) ? count($provider->getPppActiveConnections($router)) : 0;
        $hsCount = ($router && $provider) ? count($provider->getHotspotActiveUsers($router)) : 0;
        $kpis = $this->reports->dashboardKpis(includeSimulated: $this->routers->isSimulationActive($router));

        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');
        $familyToday = (int) FamilyInvoice::query()->where('status', 'paid')->where('paid_at', '>=', now($tz)->startOfDay()->utc())->sum('amount_idr');
        $familyMonth = (int) FamilyInvoice::query()->where('status', 'paid')->where('paid_at', '>=', now($tz)->startOfMonth()->utc())->sum('amount_idr');
        $pendingOrders = VoucherOrder::query()->where('payment_status', 'pending')->count();
        $isolatedMembers = FamilyMember::query()->where('status', 'isolated')->count();

        $cpu = $metric ? number_format((float) $metric->cpu_load_percent, 1).'%' : 'N/A';
        $ram = $metric ? number_format((float) $metric->memory_used_percent, 1).'%' : 'N/A';
        $uptime = Formatters::uptime($router?->uptime_seconds);

        $meldaPayBlock = '';
        $meldaGw = PaymentGateway::query()->where('provider', 'meldapay')->where('is_active', true)->first();
        $meldaClient = app(MeldaPayApiClient::class);
        if ($meldaGw && $meldaClient->isConfigured($meldaGw)) {
            $bal = Cache::remember('meldapay:admin_balance', 60, fn () => $meldaClient->getBalance($meldaGw));
            if (! empty($bal['success'])) {
                $meldaPayBlock = "\n\n💳 <b>Saldo MeldaPay:</b>\n"
                    .'• Tersedia: <b>'.Formatters::rupiah((int) ($bal['balance'] ?? 0))."</b>\n"
                    .'• Pending: <b>'.Formatters::rupiah((int) ($bal['pending_balance'] ?? 0))."</b>\n"
                    .'• Total: <b>'.Formatters::rupiah((int) ($bal['total_balance'] ?? 0)).'</b>';
            }
        }

        $text = "📊 <b>Ringkasan TRINET NOC & Omzet</b>\n\n"
            .'🖥️ <b>Router:</b> '.e($router?->name ?? 'Belum dikonfigurasi').' ('.strtoupper((string) ($router?->status ?? 'offline')).")\n"
            ."• CPU: <b>{$cpu}</b> · RAM: <b>{$ram}</b> · Uptime: <b>{$uptime}</b>\n"
            ."• PPPoE Active: <b>{$pppCount}</b> · Hotspot Active: <b>{$hsCount}</b>\n\n"
            ."💰 <b>Omzet Hari Ini:</b>\n"
            .'• Voucher: <b>'.Formatters::rupiah($kpis['today_revenue_idr'])."</b>\n"
            .'• Member Keluarga: <b>'.Formatters::rupiah($familyToday)."</b>\n\n"
            ."📈 <b>Omzet Bulan Ini:</b>\n"
            .'• Voucher: <b>'.Formatters::rupiah($kpis['month_revenue_idr'])."</b>\n"
            .'• Member Keluarga: <b>'.Formatters::rupiah($familyMonth)."</b>\n\n"
            ."⚠️ Order QRIS Pending: <b>{$pendingOrders}</b> · Member Terisolir: <b>{$isolatedMembers}</b>"
            .$meldaPayBlock;

        $this->sendOrEdit($user->telegram_chat_id, $messageId, $text, ['inline_keyboard' => [
            [['text' => '🔄 Refresh', 'callback_data' => 'adm:summary']],
            [['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']],
        ]]);
    }

    protected function showConfirmationQueue(TelegramUser $user, ?int $messageId = null): void
    {
        $orders = VoucherOrder::query()->with('profile')->where('payment_status', 'pending')->latest('id')->limit(6)->get();
        $invoices = FamilyInvoice::query()->with('member')->whereIn('status', ['unpaid', 'overdue'])->latest('id')->limit(6)->get();

        $lines = ["⏳ <b>Antrean Konfirmasi QRIS & Tagihan</b>\n"];
        $rows = [];

        if ($orders->isNotEmpty()) {
            $lines[] = '<b>Order Voucher Pending:</b>';
            foreach ($orders as $o) {
                $lines[] = "• <code>{$o->order_code}</code> — ".e($o->profile?->name ?? '-').' ('.Formatters::rupiah($o->amount_idr).')';
                $rows[] = [
                    ['text' => "✅ Lunas {$o->order_code}", 'callback_data' => "adm:ord_approve:{$o->id}"],
                    ['text' => '❌ Tolak', 'callback_data' => "adm:ord_reject:{$o->id}"],
                ];
            }
        }

        if ($invoices->isNotEmpty()) {
            $lines[] = "\n<b>Tagihan Keluarga Belum Lunas:</b>";
            foreach ($invoices as $inv) {
                $lines[] = "• <code>{$inv->invoice_number}</code> — ".e($inv->member?->family_name ?? '-').' ('.Formatters::rupiah($inv->amount_idr).')';
                $rows[] = [
                    ['text' => '✅ Lunas '.($inv->member?->access_code ?? $inv->id), 'callback_data' => "adm:inv_approve:{$inv->id}:qris"],
                    ['text' => '❌ Tolak', 'callback_data' => "adm:inv_reject:{$inv->id}"],
                ];
            }
        }

        if ($orders->isEmpty() && $invoices->isEmpty()) {
            $lines[] = '✅ Tidak ada antrean konfirmasi saat ini.';
        }

        $rows[] = [['text' => '🔄 Refresh Antrean', 'callback_data' => 'adm:queue'], ['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']];
        $this->sendOrEdit($user->telegram_chat_id, $messageId, implode("\n", $lines), ['inline_keyboard' => $rows]);
    }

    protected function approveVoucherOrder(TelegramUser $user, int $orderId): void
    {
        $order = VoucherOrder::query()->with('profile')->find($orderId);
        if (! $order) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Order tidak ditemukan.');

            return;
        }

        try {
            $actor = $this->adminActor();
            $updated = $this->checkout->confirmManualPayment($order, $actor);
            $this->customerHandler->notifyBuyerOrderFulfilled($updated);

            $codes = $updated->items->pluck('voucher.username')->filter()->implode(', ');
            $this->api->sendMessage(
                $user->telegram_chat_id,
                "✅ Order <code>{$updated->order_code}</code> <b>LUNAS</b> & voucher (<code>".e($codes ?: 'pending').'</code>) telah dikirim ke pembeli!',
                ['inline_keyboard' => [[['text' => '⏳ Lihat Antrean', 'callback_data' => 'adm:queue'], ['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']]]]
            );
        } catch (Throwable $e) {
            $this->api->sendMessage($user->telegram_chat_id, '❌ Gagal konfirmasi order: '.e($e->getMessage()));
        }
    }

    protected function rejectVoucherOrder(TelegramUser $user, int $orderId): void
    {
        $order = VoucherOrder::query()->find($orderId);
        if (! $order) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Order tidak ditemukan.');

            return;
        }

        if ($order->payment_status === 'pending') {
            $order->forceFill(['payment_status' => 'cancelled'])->save();
        }

        $buyerChatId = Cache::get("telegram:order_buyer:{$order->order_code}");
        if ($buyerChatId) {
            $this->api->sendMessage((string) $buyerChatId, "❌ Pembayaran untuk Order <code>{$order->order_code}</code> belum dapat diverifikasi / ditolak oleh Admin. Hubungi Admin jika Anda sudah mentransfer.");
        }

        $this->api->sendMessage($user->telegram_chat_id, "❌ Order <code>{$order->order_code}</code> ditolak dan pembeli telah diberitahu.");
    }

    protected function approveFamilyInvoice(TelegramUser $user, int $invoiceId, string $method = 'qris'): void
    {
        $invoice = FamilyInvoice::query()->with('member')->find($invoiceId);
        if (! $invoice) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Tagihan tidak ditemukan.');

            return;
        }

        try {
            $updated = $this->familyBilling->markInvoicePaid($invoice, $method, $this->adminActor(), null, 'Dikonfirmasi Admin via Telegram Bot');
            $this->familyHandler->sendPaidReceipt($updated);

            $this->api->sendMessage(
                $user->telegram_chat_id,
                "✅ Tagihan <code>{$updated->invoice_number}</code> (<b>".e($updated->member?->family_name ?? '-')."</b>) ditandai <b>LUNAS ({$method})</b>. Tempo maju +1 bulan, MikroTik aktif, dan kwitansi terkirim ke member!",
                ['inline_keyboard' => [[['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']]]]
            );
        } catch (Throwable $e) {
            $this->api->sendMessage($user->telegram_chat_id, '❌ Gagal melunasi tagihan: '.e($e->getMessage()));
        }
    }

    protected function rejectFamilyInvoice(TelegramUser $user, int $invoiceId): void
    {
        $invoice = FamilyInvoice::query()->with('member')->find($invoiceId);
        if (! $invoice) {
            return;
        }

        $chatId = Cache::get("telegram:family_invoice_chat:{$invoice->id}");
        if ($chatId) {
            $this->api->sendMessage((string) $chatId, "❌ Bukti transfer untuk tagihan <code>{$invoice->invoice_number}</code> ditolak Admin. Silakan kirim ulang bukti transfer yang jelas atau hubungi Admin.");
        }

        $this->api->sendMessage($user->telegram_chat_id, "❌ Bukti tagihan <code>{$invoice->invoice_number}</code> ditolak.");
    }

    protected function showMembersList(TelegramUser $user, int $page, ?int $messageId = null): void
    {
        $perPage = 6;
        $total = FamilyMember::query()->count();
        $members = FamilyMember::query()->orderBy('next_due_date')->forPage($page, $perPage)->get();

        $rows = [[['text' => '🔎 Cari Member Keluarga', 'callback_data' => 'adm:member_search']]];
        foreach ($members as $m) {
            $dot = match ($m->status) {
                'active' => '🟢',
                'due_soon' => '🔵',
                'grace_period' => '🟡',
                default => '🔴',
            };
            $rows[] = [[
                'text' => "{$dot} {$m->family_name} ({$m->access_code}) — ".Formatters::rupiah($m->monthly_price_idr),
                'callback_data' => "adm:member:{$m->id}",
            ]];
        }

        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '⬅️ Prev', 'callback_data' => 'adm:members:'.($page - 1)];
        }
        if ($page * $perPage < $total) {
            $nav[] = ['text' => 'Next ➡️', 'callback_data' => 'adm:members:'.($page + 1)];
        }
        if (! empty($nav)) {
            $rows[] = $nav;
        }
        $rows[] = [['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, "🏠 <b>Daftar Member Keluarga ({$total} Total · Hal {$page})</b>", ['inline_keyboard' => $rows]);
    }

    protected function showMemberDetail(TelegramUser $user, int $memberId, ?int $messageId = null): void
    {
        $m = FamilyMember::query()->with(['package', 'router'])->find($memberId);
        if (! $m) {
            $this->api->sendMessage($user->telegram_chat_id, '⚠️ Member tidak ditemukan.');

            return;
        }

        $router = $m->router ?? $this->routers->primaryRouter();
        $liveStatus = 'N/A';
        if ($router) {
            $prov = $this->routers->forRouter($router);
            if ($m->connection_mode === 'pppoe') {
                $ppp = collect($prov->getPppActiveConnections($router))->first(fn ($c) => strcasecmp((string) ($c['name'] ?? ''), $m->access_code) === 0);
                $liveStatus = $ppp ? '🟢 PPPoE Online ('.($ppp['address'] ?? '-').' · '.($ppp['uptime'] ?? '').')' : '⚪ PPPoE Offline';
            } else {
                $cnt = collect($prov->getHotspotActiveUsers($router))->filter(fn ($u) => strcasecmp((string) ($u['user'] ?? $u['username'] ?? ''), $m->access_code) === 0)->count();
                $liveStatus = "📶 Hotspot {$cnt}/{$m->max_devices} dev";
            }
        }

        $text = '🏠 <b>'.e($m->family_name)."</b>\n\n"
            ."• Kode Akses: <code>{$m->access_code}</code>\n"
            .'• Alamat: '.e($m->address_note ?: '-')."\n"
            .'• Status: <b>'.strtoupper($m->status)."</b>\n"
            ."• Router Live: {$liveStatus}\n"
            .'• Kecepatan: <b>'.$m->speedLabel()."</b>\n"
            .'• Tarif: <b>'.Formatters::rupiah($m->monthly_price_idr)."</b>\n"
            .'• Jatuh Tempo: <b>'.($m->next_due_date?->format('d M Y') ?? '-').'</b>';

        $isoBtn = $m->status === 'isolated'
            ? ['text' => '🔓 Buka Isolir', 'callback_data' => "adm:m_uniso:{$m->id}"]
            : ['text' => '⛔ Isolir', 'callback_data' => "adm:m_iso:{$m->id}"];

        $markup = ['inline_keyboard' => [
            [
                ['text' => '✅ Lunas (Cash)', 'callback_data' => "adm:m_paid:{$m->id}:cash"],
                ['text' => '✅ Lunas (QRIS)', 'callback_data' => "adm:m_paid:{$m->id}:qris"],
            ],
            [
                ['text' => '🔄 Sync MikroTik', 'callback_data' => "adm:m_sync:{$m->id}"],
                $isoBtn,
            ],
            [['text' => '🔗 Ambil Link Portal', 'callback_data' => "adm:m_link:{$m->id}"]],
            [['text' => '⬅️ Daftar Member', 'callback_data' => 'adm:members:1']],
        ]];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, $text, $markup);
    }

    protected function markMemberPaid(TelegramUser $user, int $memberId, string $method): void
    {
        $member = FamilyMember::query()->find($memberId);
        if (! $member) {
            return;
        }

        $invoice = FamilyInvoice::query()
            ->where('family_member_id', $member->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->latest('id')
            ->first() ?? $this->familyBilling->generateInvoice($member);

        $this->approveFamilyInvoice($user, $invoice->id, $method);
    }

    protected function showQuickPos(TelegramUser $user, ?int $messageId = null): void
    {
        $profiles = VoucherProfile::query()->where('is_active', true)->where('is_archived', false)->orderBy('price_idr')->get();
        $rows = $profiles->map(fn (VoucherProfile $p) => [[
            'text' => "🎟️ {$p->name} — ".Formatters::rupiah($p->price_idr),
            'callback_data' => "adm:pos_sell:{$p->id}",
        ]])->all();
        $rows[] = [['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, "🎟️ <b>Kasir Cepat / Buat Voucher (POS)</b>\n\nKetuk paket untuk langsung menerbitkan 1 voucher baru, sync ke MikroTik, dan mencatat ke laporan penjualan:", ['inline_keyboard' => $rows]);
    }

    protected function quickPosSell(TelegramUser $user, int $profileId): void
    {
        $profile = VoucherProfile::query()->find($profileId);
        if (! $profile) {
            return;
        }

        try {
            $sale = $this->voucherSales->sell($profile, 1, [
                'channel' => 'admin',
                'payment_method' => 'cash',
                'idempotency_key' => 'tg-pos-'.Str::uuid()->toString(),
            ], $this->adminActor());

            $voucher = $sale->items->first()?->voucher;
            $code = $voucher?->username ?? '-';
            $pass = $voucher?->getPlainPassword() ?? $code;
            $credLine = $pass === $code ? "<code>{$code}</code>" : "User: <code>{$code}</code> · Pass: <code>{$pass}</code>";

            $this->api->sendMessage(
                $user->telegram_chat_id,
                "✅ <b>Voucher POS Diterbitkan!</b>\n\n"
                ."• No. Sale: <code>{$sale->sale_number}</code>\n"
                .'• Paket: <b>'.e($profile->name).'</b> ('.Formatters::rupiah($sale->gross_amount_idr).")\n"
                ."• Kode: {$credLine}\n"
                .'• Sync Router: <b>'.strtoupper((string) ($voucher?->sync_status ?? '-')).'</b>',
                ['inline_keyboard' => [
                    [['text' => '🎟️ Buat Voucher Lagi', 'callback_data' => 'adm:pos']],
                    [['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']],
                ]]
            );
        } catch (Throwable $e) {
            $this->api->sendMessage($user->telegram_chat_id, '❌ Gagal menerbitkan voucher POS: '.e($e->getMessage()));
        }
    }

    protected function showRouterMonitor(TelegramUser $user, ?int $messageId = null): void
    {
        $routers = Router::query()->orderByDesc('is_primary')->get();
        $lines = ["📡 <b>Monitoring Router & User Aktif</b>\n"];

        foreach ($routers as $r) {
            $m = RouterMetric::query()->where('router_id', $r->id)->latest('sampled_at')->first();
            $icon = in_array($r->status, ['connected', 'simulated'], true) ? '🟢' : '🔴';
            $lines[] = "{$icon} <b>".e($r->name).'</b> ('.strtoupper($r->driver).')';
            $lines[] = '   CPU '.($m ? number_format((float) $m->cpu_load_percent, 1).'%' : 'N/A').' · RAM '.($m ? number_format((float) $m->memory_used_percent, 1).'%' : 'N/A').' · Uptime '.Formatters::uptime($r->uptime_seconds);
        }

        $this->sendOrEdit($user->telegram_chat_id, $messageId, implode("\n", $lines), ['inline_keyboard' => [
            [
                ['text' => '🔌 PPPoE Active', 'callback_data' => 'adm:ppp_active'],
                ['text' => '📶 Hotspot Active', 'callback_data' => 'adm:hs_active'],
            ],
            [['text' => '⬅️ Menu Admin', 'callback_data' => 'adm:menu']],
        ]]);
    }

    protected function showPppActiveList(TelegramUser $user, ?int $messageId = null): void
    {
        $router = $this->routers->primaryRouter();
        $list = $router ? $this->routers->forRouter($router)->getPppActiveConnections($router) : [];

        $lines = ['🔌 <b>PPPoE Active ('.count($list).")</b>\n"];
        foreach (array_slice($list, 0, 20) as $c) {
            $lines[] = '• <code>'.e((string) ($c['name'] ?? '-')).'</code> · '.e((string) ($c['address'] ?? '-')).' · '.e((string) ($c['uptime'] ?? '-'));
        }
        if (empty($list)) {
            $lines[] = '<i>Tidak ada sesi PPPoE aktif.</i>';
        }

        $this->sendOrEdit($user->telegram_chat_id, $messageId, implode("\n", $lines), ['inline_keyboard' => [
            [['text' => '🔄 Refresh', 'callback_data' => 'adm:ppp_active'], ['text' => '⬅️ Monitor', 'callback_data' => 'adm:monitor']],
        ]]);
    }

    protected function showHotspotActiveList(TelegramUser $user, ?int $messageId = null): void
    {
        $router = $this->routers->primaryRouter();
        $list = $router ? $this->routers->forRouter($router)->getHotspotActiveUsers($router) : [];

        $lines = ['📶 <b>Hotspot Active ('.count($list).")</b>\n"];
        $rows = [];
        foreach (array_slice($list, 0, 10) as $u) {
            $uname = (string) ($u['user'] ?? $u['username'] ?? '-');
            $ip = (string) ($u['address'] ?? $u['ip_address'] ?? '-');
            $id = (string) ($u['id'] ?? '');
            $lines[] = "• <code>".e($uname)."</code> · {$ip} · ".e((string) ($u['uptime'] ?? '0s'));
            if ($router && $id !== '') {
                $rows[] = [['text' => "👢 Kick {$uname}", 'callback_data' => "adm:hs_kick:{$router->id}:{$id}"]];
            }
        }
        if (empty($list)) {
            $lines[] = '<i>Tidak ada user Hotspot aktif saat ini.</i>';
        }
        $rows[] = [['text' => '🔄 Refresh', 'callback_data' => 'adm:hs_active'], ['text' => '⬅️ Monitor', 'callback_data' => 'adm:monitor']];

        $this->sendOrEdit($user->telegram_chat_id, $messageId, implode("\n", $lines), ['inline_keyboard' => $rows]);
    }

    public function ensureAdmin(TelegramUser $user): bool
    {
        if ($this->config->isAdminChatId($user->telegram_chat_id)) {
            if ($user->role !== 'admin') {
                $user->forceFill(['role' => 'admin'])->save();
            }

            return true;
        }

        $this->api->sendMessage(
            $user->telegram_chat_id,
            '🔒 <b>Akses Ditolak</b> — Fitur Admin NOC hanya dapat diakses oleh Chat ID Admin yang terdaftar di TRINET NOC.'
        );

        return false;
    }

    protected function adminActor(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first()
            ?? User::query()->firstOrFail();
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
