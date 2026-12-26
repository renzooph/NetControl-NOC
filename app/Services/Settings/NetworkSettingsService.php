<?php

namespace App\Services\Settings;

use App\Models\Alert;
use App\Models\BandwidthAssignment;
use App\Models\BandwidthPolicy;
use App\Models\BandwidthSample;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\DeviceConnection;
use App\Models\DeviceMetric;
use App\Models\IpLease;
use App\Models\LatencySample;
use App\Models\NetworkDevice;
use App\Models\NetworkEvent;
use App\Models\NetworkInterface;
use App\Models\Router;
use App\Models\RouterBackup;
use App\Models\RouterMetric;
use App\Models\SystemSetting;
use App\Models\TrafficAggregate;
use App\Models\TrafficSample;
use App\Models\UsageSummary;
use App\Models\VpnConnection;
use Illuminate\Support\Facades\DB;

/**
 * Centralized dynamic configuration service for ISP, router, simulation mode,
 * alerting thresholds, and demo data cleanup — eliminating hardcoded assumptions.
 */
class NetworkSettingsService
{
    public function isSimulationMode(): bool
    {
        $stored = SystemSetting::getValue('simulation_mode', null);
        if ($stored !== null) {
            return (bool) $stored;
        }

        return config('netcontrol.driver', 'mock') === 'mock';
    }

    public function setSimulationMode(bool $enabled, ?int $updatedBy = null): void
    {
        SystemSetting::setValue('simulation_mode', $enabled, 'network', 'boolean', false, 'Enable or disable Mock/Simulation Mode', $updatedBy);
        SystemSetting::setValue('network_driver', $enabled ? 'mock' : 'mikrotik', 'network', 'string', false, 'Active router driver', $updatedBy);

        $router = Router::query()->where('is_primary', true)->first() ?? Router::query()->first();
        if ($router) {
            $router->forceFill([
                'driver' => $enabled ? 'mock' : 'mikrotik',
                'is_simulated' => $enabled,
                'status' => $enabled ? 'simulated' : ($router->status === 'simulated' ? 'not_connected' : $router->status),
            ])->save();
        }
    }

    public function ispName(): string
    {
        return (string) SystemSetting::getValue('isp_name', config('netcontrol.isp.name', 'Primary ISP'));
    }

    public function ispDownloadMbps(): float
    {
        $val = (float) SystemSetting::getValue('isp_download_mbps', config('netcontrol.isp.download_mbps', 100));

        return max(1.0, $val);
    }

    public function ispUploadMbps(): ?float
    {
        $raw = SystemSetting::getValue('isp_upload_mbps', config('netcontrol.isp.upload_mbps'));
        if ($raw === null || $raw === '') {
            return null;
        }

        $num = (float) $raw;

        return $num > 0 ? $num : null;
    }

    public function parentQueueRatioPercent(): int
    {
        $ratio = (int) SystemSetting::getValue('parent_queue_ratio_percent', 95);

        return max(50, min(100, $ratio));
    }

    public function recommendedParentDownloadMbps(): float
    {
        return round($this->ispDownloadMbps() * ($this->parentQueueRatioPercent() / 100), 1);
    }

    public function recommendedParentUploadMbps(): ?float
    {
        $ul = $this->ispUploadMbps();

        return $ul !== null ? round($ul * ($this->parentQueueRatioPercent() / 100), 1) : null;
    }

    public function bandwidthThresholdPercent(): int
    {
        return max(20, min(100, (int) SystemSetting::getValue('bandwidth_threshold_percent', config('netcontrol.isp.bandwidth_threshold_percent', 85))));
    }

    public function idleSessionTimeoutMinutes(): int
    {
        return max(5, min(1440, (int) SystemSetting::getValue('idle_session_timeout_minutes', config('netcontrol.security.session_timeout_minutes', 60))));
    }

    public function cpuWarningPercent(): int
    {
        return max(30, min(100, (int) SystemSetting::getValue('alert_cpu_warning_percent', config('netcontrol.alerts.cpu_warning_percent', 80))));
    }

    public function ramWarningPercent(): int
    {
        return max(30, min(100, (int) SystemSetting::getValue('alert_ram_warning_percent', config('netcontrol.alerts.ram_warning_percent', 85))));
    }

    public function failureThreshold(): int
    {
        return max(1, min(20, (int) SystemSetting::getValue('alert_failure_threshold', config('netcontrol.alerts.failure_threshold', 3))));
    }

    public function bruteForceTelegramEnabled(): bool
    {
        return (bool) SystemSetting::getValue('alert_brute_force_telegram', true);
    }

    public function updateIspCapacity(
        string $ispName,
        float $downloadMbps,
        ?float $uploadMbps,
        int $parentQueueRatioPercent,
        ?int $updatedBy = null
    ): void {
        SystemSetting::setValue('isp_name', trim($ispName), 'network', 'string', false, 'ISP provider name', $updatedBy);
        SystemSetting::setValue('isp_download_mbps', $downloadMbps, 'network', 'float', false, 'ISP download ceiling (Mbps)', $updatedBy);
        SystemSetting::setValue('isp_upload_mbps', $uploadMbps !== null ? (string) $uploadMbps : '', 'network', 'string', false, 'ISP upload ceiling (Mbps)', $updatedBy);
        SystemSetting::setValue('parent_queue_ratio_percent', $parentQueueRatioPercent, 'network', 'integer', false, 'Parent queue safety ratio (%)', $updatedBy);
    }

    /**
     * Safely removes all seeded/simulated demo records without touching admin users,
     * roles, permissions, system settings, or security audit logs.
     *
     * @return array<string, int>
     */
    public function purgeSimulatedData(): array
    {
        return DB::transaction(function (): array {
            $counts = [];

            $counts['device_connections'] = DeviceConnection::query()->where('is_simulated', true)->delete();
            $counts['ip_leases'] = IpLease::query()->where('is_simulated', true)->delete();
            $counts['bandwidth_samples'] = BandwidthSample::query()->where('is_simulated', true)->delete();
            $counts['bandwidth_assignments'] = BandwidthAssignment::query()->where('sync_status', 'simulated')->delete();
            $counts['client_devices'] = ClientDevice::withTrashed()->where('is_simulated', true)->forceDelete();
            $counts['clients'] = Client::withTrashed()->where('is_simulated', true)->forceDelete();
            $counts['traffic_samples'] = TrafficSample::query()->where('is_simulated', true)->delete();
            $counts['router_metrics'] = RouterMetric::query()->where('is_simulated', true)->delete();
            $counts['device_metrics'] = DeviceMetric::query()->where('is_simulated', true)->delete();
            $counts['latency_samples'] = LatencySample::query()->where('is_simulated', true)->delete();
            $counts['network_events'] = NetworkEvent::query()->where('is_simulated', true)->delete();
            $counts['traffic_aggregates'] = TrafficAggregate::query()->where('is_simulated', true)->delete();
            $counts['usage_summaries'] = UsageSummary::query()->where('is_simulated', true)->delete();
            $counts['alerts'] = Alert::query()->where('is_simulated', true)->delete();
            $counts['network_interfaces'] = NetworkInterface::query()->where('is_simulated', true)->delete();
            $counts['network_devices'] = NetworkDevice::withTrashed()->where('is_simulated', true)->orWhere('status', 'unsupported')->forceDelete();
            $counts['vpn_connections'] = VpnConnection::query()->where('is_simulated', true)->delete();
            $counts['router_backups'] = RouterBackup::withTrashed()->where('is_simulated', true)->forceDelete();

            // Remove unreferenced seeded demo policies if they have no assignments left
            $demoPolicySlugs = [
                'global-isp-300m-baseline',
                'user-work-priority-50m',
                'user-fair-usage-35m',
                'media-scheduled-25m',
            ];
            $counts['bandwidth_policies'] = BandwidthPolicy::withTrashed()
                ->whereIn('slug', $demoPolicySlugs)
                ->whereDoesntHave('assignments')
                ->forceDelete();

            // Reset primary router simulated metadata if currently mock
            $router = Router::query()->where('is_primary', true)->first();
            if ($router && $router->isMockMode()) {
                $router->forceFill([
                    'status' => 'not_connected',
                    'is_simulated' => false,
                    'driver' => 'mikrotik',
                    'uptime_seconds' => 0,
                    'last_seen_at' => null,
                    'ros_version' => null,
                    'board_name' => null,
                    'identity' => null,
                ])->save();
            }

            SystemSetting::setValue('simulation_mode', false, 'network', 'boolean');
            SystemSetting::setValue('network_driver', 'mikrotik', 'network', 'string');

            return $counts;
        });
    }
}
