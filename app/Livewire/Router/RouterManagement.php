<?php

namespace App\Livewire\Router;

use App\Jobs\VerifyRouterRebootJob;
use App\Models\ConfigurationChange;
use App\Models\IpLease;
use App\Models\NetworkInterface;
use App\Models\RemoteAction;
use App\Models\RemoteActionLog;
use App\Models\RouterMetric;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use App\Services\WireGuard\WireGuardStatusService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Router Management')]
class RouterManagement extends Component
{
    // Connection configuration form (Section 13)
    public string $driver = 'mock';

    public string $host = '10.70.0.2';

    public string $vpnIp = '10.70.0.2';

    public string $lanIp = '192.168.88.1';

    public int $restPort = 443;

    public bool $useHttps = true;

    public bool $verifySsl = false;

    public int $timeoutSeconds = 10;

    public string $monitorUsername = 'netcontrol-ro';

    public string $monitorPassword = '';

    public string $controlUsername = 'netcontrol-ctrl';

    public string $controlPassword = '';

    public ?array $testResult = null;

    public bool $showRebootModal = false;

    public string $activeTab = 'overview'; // overview | interfaces | leases | connections | queues | config

    public function mount(RouterProviderManager $providers): void
    {
        $router = $providers->primaryRouter();
        if ($router) {
            $this->driver = $router->driver;
            $this->host = $router->host;
            $this->vpnIp = $router->vpn_ip;
            $this->lanIp = $router->lan_ip;
            $this->restPort = $router->rest_port;
            $this->useHttps = $router->use_https;
            $this->verifySsl = $router->verify_ssl;
            $this->timeoutSeconds = $router->timeout_seconds;
            $this->monitorUsername = (string) $router->monitor_username;
            $this->controlUsername = (string) $router->control_username;
        }
    }

    public function saveConnectionConfig(RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('router.configure'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $data = $this->validate([
            'driver' => ['required', 'in:mock,mikrotik'],
            'host' => ['required', 'string', 'max:255'],
            'vpnIp' => ['required', 'ip'],
            'lanIp' => ['required', 'ip'],
            'restPort' => ['required', 'integer', 'min:1', 'max:65535'],
            'useHttps' => ['boolean'],
            'verifySsl' => ['boolean'],
            'timeoutSeconds' => ['required', 'integer', 'min:2', 'max:60'],
            'monitorUsername' => ['required', 'string', 'max:100'],
            'monitorPassword' => ['nullable', 'string', 'max:255'],
            'controlUsername' => ['required', 'string', 'max:100'],
            'controlPassword' => ['nullable', 'string', 'max:255'],
        ]);

        $old = $router->only(['driver', 'host', 'vpn_ip', 'rest_port', 'use_https', 'monitor_username', 'control_username']);

        $router->fill([
            'driver' => $data['driver'],
            'host' => $data['host'],
            'vpn_ip' => $data['vpnIp'],
            'lan_ip' => $data['lanIp'],
            'rest_port' => $data['restPort'],
            'use_https' => $data['useHttps'],
            'verify_ssl' => $data['verifySsl'],
            'timeout_seconds' => $data['timeoutSeconds'],
            'monitor_username' => $data['monitorUsername'],
            'control_username' => $data['controlUsername'],
            'is_simulated' => $data['driver'] === 'mock',
            'status' => $data['driver'] === 'mock' ? 'simulated' : 'not_connected',
        ]);

        if ($this->monitorPassword !== '') {
            $router->setMonitorPassword($this->monitorPassword);
        }
        if ($this->controlPassword !== '') {
            $router->setControlPassword($this->controlPassword);
        }

        $router->save();
        $this->monitorPassword = '';
        $this->controlPassword = '';

        ConfigurationChange::query()->create([
            'router_id' => $router->id,
            'user_id' => auth()->id(),
            'change_type' => 'router_connection_updated',
            'summary' => "Updated router connection settings (driver={$router->driver}, vpn_ip={$router->vpn_ip}:{$router->rest_port}).",
            'before_state' => $old,
            'after_state' => $router->only(['driver', 'host', 'vpn_ip', 'rest_port', 'use_https', 'monitor_username', 'control_username']),
            'applied_via' => 'dashboard',
            'status' => 'applied',
            'applied_at' => now()->utc(),
        ]);

        $audit->log('router.config_updated', 'router', "Updated router connection config (driver={$router->driver}).", $router, $old, ['driver' => $router->driver, 'vpn_ip' => $router->vpn_ip]);
        $this->dispatch('noc-toast', message: 'Router connection settings saved securely (credentials encrypted). No router config was modified.', type: 'success');
    }

    public function testConnection(RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('router.view'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $res = $providers->forRouter($router)->testConnection($router);
        $this->testResult = $res->toArray();

        RemoteAction::query()->create([
            'router_id' => $router->id,
            'user_id' => auth()->id(),
            'action_type' => 'test_connection',
            'status' => $res->isSimulated ? 'simulated' : ($res->success ? 'succeeded' : 'failed'),
            'requires_confirmation' => false,
            'verification_status' => $res->success ? 'verified' : 'failed',
            'verification_notes' => $res->message,
            'is_simulated' => $res->isSimulated,
            'executed_at' => now()->utc(),
            'completed_at' => now()->utc(),
        ]);

        $audit->log('router.test_connection', 'router', "Tested router connection ({$res->driver}): {$res->status}.", $router);
        $this->dispatch('noc-toast', message: $res->message, type: $res->success ? 'success' : 'error');
    }

    public function pollRouter(RouterProviderManager $providers, NetworkMonitoringService $monitoring): void
    {
        abort_unless(auth()->user()?->hasPermission('monitoring.poll'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $monitoring->runFullPollCycle($router);
        $this->dispatch('noc-toast', message: 'Router telemetry polled.', type: 'success');
    }

    public function confirmReboot(RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('router.reboot'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $provider = $providers->forRouter($router);
        $previousUptime = (int) $router->uptime_seconds;
        $result = $provider->reboot($router);

        $action = RemoteAction::query()->create([
            'router_id' => $router->id,
            'user_id' => auth()->id(),
            'action_type' => 'reboot',
            'status' => $result->status,
            'requires_confirmation' => true,
            'confirmed_at' => now()->utc(),
            'parameters' => ['previous_uptime_seconds' => $previousUptime],
            'verification_status' => $result->verificationStatus,
            'verification_notes' => $result->verificationNotes,
            'is_simulated' => $result->isSimulated,
            'executed_at' => now()->utc(),
            'completed_at' => $result->success ? null : now()->utc(),
        ]);

        RemoteActionLog::query()->create([
            'remote_action_id' => $action->id,
            'step' => 'dispatch_reboot',
            'level' => $result->success ? 'info' : 'error',
            'message' => $result->message,
            'logged_at' => now()->utc(),
        ]);

        if ($result->success) {
            if ($provider->isSimulated()) {
                VerifyRouterRebootJob::dispatchSync($action->id, $previousUptime);
            } else {
                // Delay post-reboot verification so physical MikroTik has time to restart
                VerifyRouterRebootJob::dispatch($action->id, $previousUptime)->delay(now()->addSeconds(45));
            }
        }

        $audit->log('router.reboot', 'router', "Triggered router reboot ({$result->status}).", $router);
        $this->showRebootModal = false;
        $this->dispatch('noc-toast', message: $result->message, type: $result->success ? 'warning' : 'error');
    }

    public function render(RouterProviderManager $providers, WireGuardStatusService $wireGuard)
    {
        $router = $providers->primaryRouter();
        $provider = $router ? $providers->forRouter($router) : null;

        $activeConnections = [];
        $queues = [];
        if ($router && $provider) {
            try {
                if ($this->activeTab === 'connections') {
                    $activeConnections = $provider->getActiveConnections($router);
                }
                if ($this->activeTab === 'queues') {
                    $queues = $provider->getQueues($router);
                }
            } catch (\Throwable) {
                // Gracefully render empty when offline
            }
        }

        return view('livewire.router.router-management', [
            'router' => $router,
            'latestMetric' => $router ? RouterMetric::query()->where('router_id', $router->id)->latest('sampled_at')->first() : null,
            'interfaces' => $router ? NetworkInterface::query()->where('router_id', $router->id)->orderBy('role')->get() : collect(),
            'leases' => $router ? IpLease::query()->with('clientDevice.client')->where('router_id', $router->id)->orderBy('ip_address')->get() : collect(),
            'vpnSummary' => $wireGuard->summary($router),
            'activeConnections' => $activeConnections,
            'queues' => $queues,
        ]);
    }
}
