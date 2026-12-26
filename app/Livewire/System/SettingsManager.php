<?php

namespace App\Livewire\System;

use App\Models\NotificationChannel;
use App\Models\SystemSetting;
use App\Services\Notification\TelegramNotificationService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use App\Services\Settings\NetworkSettingsService;
use App\Services\WireGuard\WireGuardStatusService;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('System Settings')]
class SettingsManager extends Component
{
    public string $appName = 'NetControl NOC';

    public string $displayTimezone = 'Asia/Jakarta';

    public bool $simulationMode = true;

    public string $ispName = 'Primary ISP';

    public float $ispDownloadMbps = 300;

    public string $ispUploadMbps = '';

    public int $parentQueueRatio = 95;

    public int $bandwidthThreshold = 85;

    public int $idleSessionTimeout = 60;

    public int $alertFailureThreshold = 3;

    public int $alertCpuWarning = 80;

    public int $alertRamWarning = 85;

    public bool $alertBruteForceTelegram = true;

    public int $intervalHeartbeat = 15;

    public int $intervalMetrics = 30;

    public int $intervalTraffic = 10;

    public int $intervalClients = 30;

    public int $intervalDevices = 60;

    public int $dataRetentionDays = 90;

    public int $backupRetentionCount = 30;

    public bool $showPurgeModal = false;

    public function mount(NetworkSettingsService $settings): void
    {
        $this->appName = (string) SystemSetting::getValue('app_name', 'NetControl NOC');
        $this->displayTimezone = (string) SystemSetting::getValue('display_timezone', 'Asia/Jakarta');
        $this->simulationMode = $settings->isSimulationMode();
        $this->ispName = $settings->ispName();
        $this->ispDownloadMbps = $settings->ispDownloadMbps();
        $this->ispUploadMbps = $settings->ispUploadMbps() !== null ? (string) $settings->ispUploadMbps() : '';
        $this->parentQueueRatio = $settings->parentQueueRatioPercent();
        $this->bandwidthThreshold = $settings->bandwidthThresholdPercent();
        $this->idleSessionTimeout = $settings->idleSessionTimeoutMinutes();
        $this->alertFailureThreshold = $settings->failureThreshold();
        $this->alertCpuWarning = $settings->cpuWarningPercent();
        $this->alertRamWarning = $settings->ramWarningPercent();
        $this->alertBruteForceTelegram = $settings->bruteForceTelegramEnabled();

        $this->intervalHeartbeat = (int) SystemSetting::getValue('interval_heartbeat_sec', 15);
        $this->intervalMetrics = (int) SystemSetting::getValue('interval_metrics_sec', 30);
        $this->intervalTraffic = (int) SystemSetting::getValue('interval_traffic_sec', 10);
        $this->intervalClients = (int) SystemSetting::getValue('interval_clients_sec', 30);
        $this->intervalDevices = (int) SystemSetting::getValue('interval_devices_sec', 60);
        $this->dataRetentionDays = (int) SystemSetting::getValue('data_retention_days', 90);
        $this->backupRetentionCount = (int) SystemSetting::getValue('backup_retention_count', 30);
    }

    public function toggleSimulationMode(NetworkSettingsService $settings, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $this->simulationMode = ! $this->simulationMode;
        $settings->setSimulationMode($this->simulationMode, auth()->id());

        $audit->log(
            'settings.simulation_toggled',
            'system',
            'Toggled Simulation Mode to '.($this->simulationMode ? 'ON' : 'OFF').'.',
            null,
            null,
            ['simulation_mode' => $this->simulationMode]
        );

        $this->dispatch(
            'noc-toast',
            message: $this->simulationMode
                ? 'Demo / Simulation Mode enabled.'
                : 'Production Mode enabled (MikroTik REST API driver active).',
            type: 'info'
        );
    }

    public function confirmPurgeDemoData(NetworkSettingsService $settings, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $counts = $settings->purgeSimulatedData();
        $this->simulationMode = false;
        $this->showPurgeModal = false;

        $totalRemoved = array_sum($counts);
        $audit->log(
            'settings.demo_purged',
            'system',
            "Purged {$totalRemoved} simulated/demo records and switched to Production Mode.",
            null,
            null,
            $counts
        );

        $this->dispatch('noc-toast', message: "Cleared {$totalRemoved} simulated/demo records. Production Mode is now active.", type: 'success');
    }

    public function sendTestTelegram(TelegramNotificationService $telegram, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $channel = NotificationChannel::query()->firstOrCreate(
            ['type' => 'telegram'],
            ['name' => 'Primary NOC Telegram Bot']
        );

        $log = $telegram->sendTestNotification($channel);
        $audit->log('telegram.test', 'alerts', "Sent test Telegram alert from Settings (status={$log->status}).", $channel);

        $this->dispatch(
            'noc-toast',
            message: $log->status === 'sent'
                ? 'Test Telegram alert sent successfully!'
                : 'Telegram test failed: '.($log->error_message ?? 'Check bot token & chat ID in Alerts → Telegram Bot.'),
            type: $log->status === 'sent' ? 'success' : 'error'
        );
    }

    public function saveSettings(NetworkSettingsService $settings, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $this->validate([
            'appName' => ['required', 'string', 'max:100'],
            'displayTimezone' => ['required', 'timezone'],
            'ispName' => ['required', 'string', 'max:100'],
            'ispDownloadMbps' => ['required', 'numeric', 'min:1', 'max:100000'],
            'ispUploadMbps' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'parentQueueRatio' => ['required', 'integer', 'min:50', 'max:100'],
            'bandwidthThreshold' => ['required', 'integer', 'min:20', 'max:100'],
            'idleSessionTimeout' => ['required', 'integer', 'min:5', 'max:1440'],
            'alertFailureThreshold' => ['required', 'integer', 'min:1', 'max:20'],
            'alertCpuWarning' => ['required', 'integer', 'min:30', 'max:100'],
            'alertRamWarning' => ['required', 'integer', 'min:30', 'max:100'],
            'intervalHeartbeat' => ['required', 'integer', 'min:5', 'max:300'],
            'intervalMetrics' => ['required', 'integer', 'min:10', 'max:600'],
            'intervalTraffic' => ['required', 'integer', 'min:5', 'max:300'],
            'intervalClients' => ['required', 'integer', 'min:10', 'max:600'],
            'intervalDevices' => ['required', 'integer', 'min:15', 'max:900'],
            'dataRetentionDays' => ['required', 'integer', 'min:7', 'max:365'],
            'backupRetentionCount' => ['required', 'integer', 'min:5', 'max:365'],
        ]);

        $uid = auth()->id();
        SystemSetting::setValue('app_name', $this->appName, 'general', 'string', false, null, $uid);
        SystemSetting::setValue('display_timezone', $this->displayTimezone, 'general', 'string', false, null, $uid);

        $uploadVal = ($this->ispUploadMbps !== '' && is_numeric($this->ispUploadMbps)) ? (float) $this->ispUploadMbps : null;
        $settings->updateIspCapacity($this->ispName, $this->ispDownloadMbps, $uploadVal, $this->parentQueueRatio, $uid);

        SystemSetting::setValue('bandwidth_threshold_percent', $this->bandwidthThreshold, 'network', 'integer', false, null, $uid);
        SystemSetting::setValue('idle_session_timeout_minutes', $this->idleSessionTimeout, 'security', 'integer', false, null, $uid);
        SystemSetting::setValue('alert_failure_threshold', $this->alertFailureThreshold, 'alerts', 'integer', false, null, $uid);
        SystemSetting::setValue('alert_cpu_warning_percent', $this->alertCpuWarning, 'alerts', 'integer', false, null, $uid);
        SystemSetting::setValue('alert_ram_warning_percent', $this->alertRamWarning, 'alerts', 'integer', false, null, $uid);
        SystemSetting::setValue('alert_brute_force_telegram', $this->alertBruteForceTelegram, 'alerts', 'boolean', false, null, $uid);

        SystemSetting::setValue('interval_heartbeat_sec', $this->intervalHeartbeat, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_metrics_sec', $this->intervalMetrics, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_traffic_sec', $this->intervalTraffic, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_clients_sec', $this->intervalClients, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_devices_sec', $this->intervalDevices, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('data_retention_days', $this->dataRetentionDays, 'retention', 'integer', false, null, $uid);
        SystemSetting::setValue('backup_retention_count', $this->backupRetentionCount, 'backup', 'integer', false, null, $uid);

        $audit->log('settings.updated', 'system', 'Updated NetControl NOC system, ISP, security, and alert settings.');
        $this->dispatch('noc-toast', message: 'All system settings saved.', type: 'success');
    }

    public function render(RouterProviderManager $providers, WireGuardStatusService $wireGuard)
    {
        $router = $providers->primaryRouter();
        $telegram = NotificationChannel::query()->where('type', 'telegram')->first();

        $logLines = [];
        $logFile = storage_path('logs/laravel.log');
        if (File::exists($logFile)) {
            $lines = explode("\n", trim(File::get($logFile)));
            $logLines = array_slice($lines, -25);
        }

        return view('livewire.system.settings-manager', [
            'router' => $router,
            'vpn' => $wireGuard->summary($router),
            'telegram' => $telegram,
            'logLines' => $logLines,
        ]);
    }
}
