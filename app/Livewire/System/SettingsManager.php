<?php

namespace App\Livewire\System;

use App\Models\NotificationChannel;
use App\Models\SystemSetting;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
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

    public float $ispDownloadMbps = 300;

    public string $ispUploadMbps = '';

    public int $bandwidthThreshold = 85;

    public int $intervalHeartbeat = 15;

    public int $intervalMetrics = 30;

    public int $intervalTraffic = 10;

    public int $intervalClients = 30;

    public int $intervalDevices = 60;

    public int $dataRetentionDays = 90;

    public int $backupRetentionCount = 30;

    public function mount(): void
    {
        $this->appName = (string) SystemSetting::getValue('app_name', 'NetControl NOC');
        $this->displayTimezone = (string) SystemSetting::getValue('display_timezone', 'Asia/Jakarta');
        $this->ispDownloadMbps = (float) SystemSetting::getValue('isp_download_mbps', 300);
        $this->ispUploadMbps = (string) SystemSetting::getValue('isp_upload_mbps', '');
        $this->bandwidthThreshold = (int) SystemSetting::getValue('bandwidth_threshold_percent', 85);
        $this->intervalHeartbeat = (int) SystemSetting::getValue('interval_heartbeat_sec', 15);
        $this->intervalMetrics = (int) SystemSetting::getValue('interval_metrics_sec', 30);
        $this->intervalTraffic = (int) SystemSetting::getValue('interval_traffic_sec', 10);
        $this->intervalClients = (int) SystemSetting::getValue('interval_clients_sec', 30);
        $this->intervalDevices = (int) SystemSetting::getValue('interval_devices_sec', 60);
        $this->dataRetentionDays = (int) SystemSetting::getValue('data_retention_days', 90);
        $this->backupRetentionCount = (int) SystemSetting::getValue('backup_retention_count', 30);
    }

    public function saveSettings(AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $this->validate([
            'appName' => ['required', 'string', 'max:100'],
            'displayTimezone' => ['required', 'timezone'],
            'ispDownloadMbps' => ['required', 'numeric', 'min:1', 'max:10000'],
            'ispUploadMbps' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'bandwidthThreshold' => ['required', 'integer', 'min:20', 'max:100'],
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
        SystemSetting::setValue('isp_download_mbps', $this->ispDownloadMbps, 'network', 'float', false, null, $uid);
        SystemSetting::setValue('isp_upload_mbps', $this->ispUploadMbps, 'network', 'string', false, null, $uid);
        SystemSetting::setValue('bandwidth_threshold_percent', $this->bandwidthThreshold, 'network', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_heartbeat_sec', $this->intervalHeartbeat, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_metrics_sec', $this->intervalMetrics, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_traffic_sec', $this->intervalTraffic, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_clients_sec', $this->intervalClients, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('interval_devices_sec', $this->intervalDevices, 'monitoring', 'integer', false, null, $uid);
        SystemSetting::setValue('data_retention_days', $this->dataRetentionDays, 'retention', 'integer', false, null, $uid);
        SystemSetting::setValue('backup_retention_count', $this->backupRetentionCount, 'backup', 'integer', false, null, $uid);

        $audit->log('settings.updated', 'system', 'Updated NetControl NOC system settings.');
        $this->dispatch('noc-toast', message: 'System settings saved.', type: 'success');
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
