<?php

use App\Http\Controllers\Api\PrometheusController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\HotspotExportController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\SimulationModeController;
use App\Livewire\Backups\BackupsManager;
use App\Livewire\Bandwidth\BandwidthManager;
use App\Livewire\Billing\BillingManager;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Family\FamilyMembersManager;
use App\Livewire\Finance\FinanceReports;
use App\Livewire\Hotspot\HotspotActiveUsers;
use App\Livewire\Hotspot\HotspotDashboard;
use App\Livewire\Hotspot\HotspotPortalGenerator;
use App\Livewire\Hotspot\HotspotSettings;
use App\Livewire\Hotspot\QrisOrdersManager;
use App\Livewire\Hotspot\ResellersManager;
use App\Livewire\Hotspot\VoucherGenerator;
use App\Livewire\Hotspot\VoucherProfilesManager;
use App\Livewire\Hotspot\VoucherSalesHistory;
use App\Livewire\Hotspot\VouchersIndex;
use App\Livewire\Monitoring\AlertsManager;
use App\Livewire\Monitoring\AnalyticsView;
use App\Livewire\Monitoring\EventsLog;
use App\Livewire\Monitoring\LiveTraffic;
use App\Livewire\Network\ClientsManager;
use App\Livewire\Network\DevicesManager;
use App\Livewire\Network\TopologyView;
use App\Livewire\Notifications\NotificationCenter;
use App\Livewire\Portal\BuyVoucher;
use App\Livewire\Portal\MemberPortal;
use App\Livewire\Portal\OrderCheck;
use App\Livewire\Pos\CashierPos;
use App\Livewire\QoS\AntiLagQosCenter;
use App\Livewire\Reseller\ResellerPortal;
use App\Livewire\Router\RemoteActionsHistory;
use App\Livewire\Router\RouterManagement;
use App\Livewire\Settings\PaymentGatewaysSettings;
use App\Livewire\Settings\TelegramBotManager;
use App\Livewire\System\AuditLogsView;
use App\Livewire\System\ProfileSecurity;
use App\Livewire\System\SettingsManager;
use App\Livewire\System\UsersManager;
use Illuminate\Support\Facades\Route;

// Prometheus scrape endpoint (protected by PROMETHEUS_BEARER_TOKEN)
Route::get('/metrics', PrometheusController::class)->name('prometheus.metrics');

// ============================================================================
// TRINET PUBLIC WEBSITE, KYC LEGAL PAGES, VOUCHER STORE & MEMBER PORTAL
// Root domain (trinet.web.id) ALWAYS serves the public site (never redirects to admin login)
// ============================================================================
Route::get('/', function (\Illuminate\Http\Request $request, PublicSiteController $public) {
    $nocHost = (string) config('netcontrol.hotspot.noc_subdomain', 'noc.trinet.web.id');
    if (strcasecmp($request->getHost(), $nocHost) === 0) {
        return redirect()->route('dashboard');
    }

    return $public->home();
})->name('public.home');

Route::get('/paket', [PublicSiteController::class, 'packages'])->name('public.packages');
Route::get('/tentang', fn (PublicSiteController $c) => $c->legal('tentang'))->name('public.about');
Route::get('/syarat-ketentuan', fn (PublicSiteController $c) => $c->legal('syarat-ketentuan'))->name('public.terms');
Route::get('/kebijakan-privasi', fn (PublicSiteController $c) => $c->legal('kebijakan-privasi'))->name('public.privacy');
Route::get('/kebijakan-pengembalian', fn (PublicSiteController $c) => $c->legal('kebijakan-pengembalian'))->name('public.refund');
Route::get('/captive-portal', [PublicSiteController::class, 'captivePreview'])->name('public.captive');

// Self-Service Voucher Store, Order Lookup & Member Portal (Rate Limited, Mobile-First)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/voucher', BuyVoucher::class)->name('portal.voucher');
    Route::get('/buy', BuyVoucher::class)->name('portal.buy');
    Route::get('/cek-pesanan', OrderCheck::class)->name('portal.order-check');
    Route::get('/order/check', OrderCheck::class)->name('portal.order-check.legacy');
    Route::get('/member', MemberPortal::class)->name('portal.member');
    Route::get('/m/{code}/{token}', MemberPortal::class)->name('portal.member.direct');
});

// Authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');

    Route::get('/two-factor-challenge', [TwoFactorController::class, 'showChallenge'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorController::class, 'verify'])->name('two-factor.verify');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// ============================================================================
// AUTHENTICATED TRINET NOC CONTROLLER (/admin or noc.trinet.web.id)
// ============================================================================
Route::middleware(['auth', 'active', 'idle.timeout'])->group(function () {
    Route::get('/admin', Overview::class)
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    Route::get('/profile', ProfileSecurity::class)->name('profile.security');

    Route::post('/system/simulation-mode', [SimulationModeController::class, 'toggle'])
        ->middleware('permission:settings.manage')
        ->name('simulation.toggle');

    // FAMILY MONTHLY MEMBERS & ANTI-LAG QoS
    Route::get('/family', FamilyMembersManager::class)
        ->middleware('permission:billing.manage')
        ->name('family.index');

    Route::get('/qos', AntiLagQosCenter::class)
        ->middleware('permission:bandwidth.view')
        ->name('qos.index');

    // NETWORK
    Route::get('/clients', ClientsManager::class)
        ->middleware('permission:clients.view')
        ->name('clients.index');

    Route::get('/devices', DevicesManager::class)
        ->middleware('permission:devices.view')
        ->name('devices.index');

    Route::get('/bandwidth', BandwidthManager::class)
        ->middleware('permission:bandwidth.view')
        ->name('bandwidth.index');

    Route::get('/topology', TopologyView::class)
        ->middleware('permission:devices.view')
        ->name('topology.index');

    // MONITORING
    Route::get('/live-traffic', LiveTraffic::class)
        ->middleware('permission:monitoring.view')
        ->name('traffic.index');

    Route::get('/analytics', AnalyticsView::class)
        ->middleware('permission:analytics.view')
        ->name('analytics.index');

    Route::get('/alerts', AlertsManager::class)
        ->middleware('permission:alerts.view')
        ->name('alerts.index');

    Route::get('/events', EventsLog::class)
        ->middleware('permission:monitoring.view')
        ->name('events.index');

    // HOTSPOT & VOUCHER PLATFORM
    Route::prefix('hotspot')->name('hotspot.')->group(function () {
        Route::get('/', HotspotDashboard::class)
            ->middleware('permission:hotspot.view')
            ->name('dashboard');

        Route::get('/packages', VoucherProfilesManager::class)
            ->middleware('permission:voucher.view')
            ->name('packages');

        Route::get('/generate', VoucherGenerator::class)
            ->middleware('permission:voucher.generate')
            ->name('generate');

        Route::get('/vouchers', VouchersIndex::class)
            ->middleware('permission:voucher.view')
            ->name('vouchers');

        Route::get('/vouchers/print', [HotspotExportController::class, 'printVouchers'])
            ->middleware('permission:voucher.print')
            ->name('vouchers.print');

        Route::get('/batches/{batch}/csv', [HotspotExportController::class, 'downloadBatchCsv'])
            ->middleware('permission:voucher.view')
            ->name('batches.csv');

        Route::get('/active', HotspotActiveUsers::class)
            ->middleware('permission:hotspot.view')
            ->name('active');

        Route::get('/sales', VoucherSalesHistory::class)
            ->middleware('permission:voucher.view')
            ->name('sales');

        Route::get('/resellers', ResellersManager::class)
            ->middleware('permission:reseller.manage')
            ->name('resellers');

        Route::get('/qris-orders', QrisOrdersManager::class)
            ->middleware('permission:payment.view')
            ->name('qris-orders');

        Route::get('/portal', HotspotPortalGenerator::class)
            ->middleware('permission:router.manage')
            ->name('portal');

        Route::get('/portal/download-zip', [HotspotExportController::class, 'downloadCaptivePortalZip'])
            ->middleware('permission:router.manage')
            ->name('portal.download-zip');

        Route::get('/settings', HotspotSettings::class)
            ->middleware('permission:router.manage')
            ->name('settings');
    });

    // DEDICATED CASHIER POS
    Route::get('/pos', CashierPos::class)
        ->middleware('permission:voucher.sell')
        ->name('pos.index');

    // ISOLATED RESELLER PORTAL
    Route::get('/reseller', ResellerPortal::class)
        ->middleware('permission:voucher.sell')
        ->name('reseller.portal');

    // RT/RW NET BILLING, FINANCE & NOTIFICATIONS
    Route::get('/billing', BillingManager::class)
        ->middleware('permission:billing.manage')
        ->name('billing.index');

    Route::get('/finance', FinanceReports::class)
        ->middleware('permission:reports.view')
        ->name('finance.index');

    Route::get('/finance/export-csv', [HotspotExportController::class, 'exportFinanceCsv'])
        ->middleware('permission:reports.export')
        ->name('finance.export-csv');

    Route::get('/notifications', NotificationCenter::class)
        ->middleware('permission:settings.manage')
        ->name('notifications.index');

    Route::get('/telegram-bot', TelegramBotManager::class)
        ->middleware('permission:settings.manage')
        ->name('telegram.index');

    // MANAGEMENT
    Route::get('/router', RouterManagement::class)
        ->middleware('permission:router.view')
        ->name('router.index');

    Route::get('/remote-actions', RemoteActionsHistory::class)
        ->middleware('permission:router.view')
        ->name('remote-actions.index');

    Route::get('/backups', BackupsManager::class)
        ->middleware('permission:backups.view')
        ->name('backups.index');

    Route::get('/backups/{backup}/download', BackupDownloadController::class)
        ->middleware('permission:backups.view')
        ->name('backups.download');

    // SYSTEM
    Route::get('/users', UsersManager::class)
        ->middleware('permission:users.manage')
        ->name('users.index');

    Route::get('/settings', SettingsManager::class)
        ->middleware('permission:settings.manage')
        ->name('settings.index');

    Route::get('/settings/payment-gateways', PaymentGatewaysSettings::class)
        ->middleware('permission:settings.manage')
        ->name('settings.payment-gateways');

    Route::get('/audit-logs', AuditLogsView::class)
        ->middleware('permission:audit.view')
        ->name('audit-logs.index');
});
