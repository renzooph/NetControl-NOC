<?php

use App\Http\Controllers\Api\PrometheusController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\SimulationModeController;
use App\Livewire\Backups\BackupsManager;
use App\Livewire\Bandwidth\BandwidthManager;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Monitoring\AlertsManager;
use App\Livewire\Monitoring\AnalyticsView;
use App\Livewire\Monitoring\EventsLog;
use App\Livewire\Monitoring\LiveTraffic;
use App\Livewire\Network\ClientsManager;
use App\Livewire\Network\DevicesManager;
use App\Livewire\Network\TopologyView;
use App\Livewire\Router\RemoteActionsHistory;
use App\Livewire\Router\RouterManagement;
use App\Livewire\System\AuditLogsView;
use App\Livewire\System\ProfileSecurity;
use App\Livewire\System\SettingsManager;
use App\Livewire\System\UsersManager;
use Illuminate\Support\Facades\Route;

// Prometheus scrape endpoint (protected by PROMETHEUS_BEARER_TOKEN)
Route::get('/metrics', PrometheusController::class)->name('prometheus.metrics');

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

// Authenticated NOC Application Routes (RBAC + Active + Idle Session Timeout Protected)
Route::middleware(['auth', 'active', 'idle.timeout'])->group(function () {
    Route::get('/', Overview::class)
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    Route::get('/profile', ProfileSecurity::class)->name('profile.security');

    Route::post('/system/simulation-mode', [SimulationModeController::class, 'toggle'])
        ->middleware('permission:settings.manage')
        ->name('simulation.toggle');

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

    Route::get('/audit-logs', AuditLogsView::class)
        ->middleware('permission:audit.view')
        ->name('audit-logs.index');
});
