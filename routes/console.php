<?php

use App\Jobs\CheckMonthlyBillingIsolationJob;
use App\Jobs\CheckVoucherExpirationsJob;
use App\Jobs\ExpirePendingOrdersJob;
use App\Jobs\PollClientStatusJob;
use App\Jobs\PollDeviceHealthJob;
use App\Jobs\PollInterfaceTrafficJob;
use App\Jobs\PollPendingMeldaPayPaymentsJob;
use App\Jobs\PollRouterHeartbeatJob;
use App\Jobs\PollRouterMetricsJob;
use App\Jobs\ReconcileRouterJob;
use App\Jobs\RetryFailedRouterSyncsJob;
use App\Jobs\RunDailyFamilyBillingJob;
use App\Jobs\RunScheduledRouterBackupJob;
use App\Jobs\SendDailySalesSummaryJob;
use App\Jobs\SyncHotspotActiveUsersJob;
use App\Models\Router;
use App\Services\Family\FamilyBillingService;
use App\Services\Monitoring\NetworkMonitoringService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Core NOC Monitoring Jobs
Schedule::job(new PollRouterHeartbeatJob)->everyFifteenSeconds()->withoutOverlapping();
Schedule::job(new PollInterfaceTrafficJob)->everyTenSeconds()->withoutOverlapping();
Schedule::job(new PollRouterMetricsJob)->everyThirtySeconds()->withoutOverlapping();
Schedule::job(new PollClientStatusJob)->everyThirtySeconds()->withoutOverlapping();
Schedule::job(new PollDeviceHealthJob)->everyMinute()->withoutOverlapping();
Schedule::job(new RunScheduledRouterBackupJob)->dailyAt('03:00')->withoutOverlapping();

// TRINET Hotspot, Voucher, Family Billing & QRIS Automation Engine (RB750Gr3-optimized)
Schedule::job(new SyncHotspotActiveUsersJob)->everyMinute()->withoutOverlapping();
Schedule::job(new CheckVoucherExpirationsJob)->everyTwoMinutes()->withoutOverlapping();
Schedule::job(new ExpirePendingOrdersJob)->everyTwoMinutes()->withoutOverlapping();
Schedule::job(new PollPendingMeldaPayPaymentsJob)->everyMinute()->withoutOverlapping();
Schedule::job(new RetryFailedRouterSyncsJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ReconcileRouterJob)->everyFifteenMinutes()->withoutOverlapping();
Schedule::job(new RunDailyFamilyBillingJob)->dailyAt('00:05')->withoutOverlapping(); // 07:05 WIB
Schedule::job(new CheckMonthlyBillingIsolationJob)->dailyAt('00:15')->withoutOverlapping();
Schedule::job(new SendDailySalesSummaryJob)->dailyAt('16:55')->withoutOverlapping(); // 23:55 WIB

Artisan::command('meldapay:poll-pending', function (\App\Services\Payment\MeldaPayAutoPollService $poller) {
    $res = $poller->pollPending();
    $this->info("MeldaPay Auto-Poll: orders={$res['checked_orders']} (settled={$res['settled_orders']}, expired={$res['expired_orders']}), invoices={$res['checked_invoices']} (settled={$res['settled_invoices']}), errors={$res['errors']}");
})->purpose('Poll active pending MeldaPay QRIS orders and family invoices with rate-limit pacing');

Artisan::command('trinet:billing-check', function (FamilyBillingService $billing) {
    $res = $billing->runDailyBillingCycle();
    $this->info("TRINET Family Billing Cycle: invoices={$res['invoices_generated']}, due_soon={$res['due_soon_notified']}, grace={$res['grace_marked']}, isolated={$res['isolated']}");
})->purpose('Run daily TRINET Family Member due-date, invoice, reminder, and soft-isolation checks');

Artisan::command('telegram:setup-webhook', function (\App\Services\Telegram\TelegramBotService $bot, \App\Services\Telegram\TelegramConfigService $cfg) {
    if (! $cfg->hasBotToken()) {
        $this->error('Telegram Bot Token belum dikonfigurasi (isi di Dashboard NOC → Telegram Bot atau .env TELEGRAM_BOT_TOKEN).');

        return 1;
    }

    $res = $bot->setupWebhookAndCommands();
    if ($res['ok']) {
        $this->info('Webhook Telegram berhasil didaftarkan: '.$res['webhook_url']);
        $this->info('Menu commands (/start, /menu, /beli, /cek, /member, /admin) & tombol Mini App berhasil disinkronkan.');

        return 0;
    }

    $this->error('Gagal mengatur webhook: '.($res['webhook']['description'] ?? 'Unknown error'));

    return 1;
})->purpose('Register TRINET Telegram Bot webhook, secret token, slash commands, and Mini App button');

Artisan::command('telegram:webhook-info', function (\App\Services\Telegram\TelegramApiClient $api, \App\Services\Telegram\TelegramConfigService $cfg) {
    if (! $cfg->hasBotToken()) {
        $this->error('Telegram Bot Token belum dikonfigurasi.');

        return 1;
    }

    $info = $api->getWebhookInfo();
    if (empty($info['ok'])) {
        $this->error('Gagal mengambil webhook info: '.($info['description'] ?? 'Unknown error'));

        return 1;
    }

    $r = $info['result'] ?? [];
    $this->info('URL: '.($r['url'] ?? '(kosong)'));
    $this->info('Pending updates: '.($r['pending_update_count'] ?? 0));
    $this->info('Last error: '.($r['last_error_message'] ?? 'Tidak ada'));

    return 0;
})->purpose('Check active TRINET Telegram Bot webhook status and pending update count');

Artisan::command('noc:poll', function (NetworkMonitoringService $monitoring) {
    $routers = Router::query()->get();
    if ($routers->isEmpty()) {
        $this->warn('No routers configured.');

        return;
    }

    foreach ($routers as $router) {
        $result = $monitoring->runFullPollCycle($router);
        $this->info("[{$router->name}] driver={$router->driver} status={$result['heartbeat']['status']} interfaces={$result['interfaces']} online_devices={$result['clients']['online']}");
    }
})->purpose('Run a synchronous full NOC monitoring poll cycle across all configured routers');
