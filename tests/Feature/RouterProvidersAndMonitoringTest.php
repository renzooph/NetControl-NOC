<?php

namespace Tests\Feature;

use App\Jobs\PollClientStatusJob;
use App\Jobs\PollDeviceHealthJob;
use App\Jobs\PollInterfaceTrafficJob;
use App\Jobs\PollRouterHeartbeatJob;
use App\Jobs\PollRouterMetricsJob;
use App\Models\Alert;
use App\Models\ClientDevice;
use App\Models\NetworkDevice;
use App\Models\Router;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\MikroTikRouterProvider;
use App\Services\RouterOS\MockRouterProvider;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RouterProvidersAndMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MockInfrastructureSeeder::class);
    }

    public function test_mock_router_provider_always_marks_data_as_simulated_and_hardware_disconnected(): void
    {
        $router = Router::query()->firstOrFail();
        $provider = app(MockRouterProvider::class);

        $status = $provider->getStatus($router);
        $this->assertTrue($status->isSimulated);
        $this->assertFalse($status->hardwareConnected);
        $this->assertFalse($status->remoteActionsEnabled);
        $this->assertSame('simulated', $status->status);

        $test = $provider->testConnection($router);
        $this->assertTrue($test->success);
        $this->assertTrue($test->isSimulated);
    }

    public function test_mikrotik_provider_authenticates_over_rest_api_and_returns_real_telemetry(): void
    {
        Http::preventStrayRequests();

        $router = Router::query()->firstOrFail();
        $router->driver = 'mikrotik';
        $router->is_simulated = false;
        $router->monitor_username = 'netcontrol-ro';
        $router->setMonitorPassword('StrongRoPass123!');
        $router->save();

        Http::fake([
            'https://10.70.0.2/rest/system/identity' => Http::response(['name' => 'HOME-HEX-REAL'], 200),
            'https://10.70.0.2/rest/system/resource' => Http::response([
                'version' => '7.16.2 (stable)',
                'board-name' => 'E50UG',
                'architecture-name' => 'arm',
                'uptime' => '3d4h12m5s',
                'cpu-load' => '14',
                'total-memory' => '536870912',
                'free-memory' => '336870912',
            ], 200),
            'https://10.70.0.2/rest/system/health' => Http::response([['name' => 'temperature', 'value' => '42']], 200),
            'https://10.70.0.2/rest/ip/firewall/connection/print' => Http::response(['ret' => '425'], 200),
        ]);

        $provider = app(MikroTikRouterProvider::class);

        $test = $provider->testConnection($router);
        $this->assertTrue($test->success);
        $this->assertFalse($test->isSimulated);
        $this->assertSame('HOME-HEX-REAL', $test->identity);
        $this->assertSame('7.16.2 (stable)', $test->rosVersion);

        $status = $provider->getStatus($router);
        $this->assertTrue($status->reachable);
        $this->assertTrue($status->hardwareConnected);
        $this->assertFalse($status->isSimulated);

        $metrics = $provider->getSystemMetrics($router);
        $this->assertFalse($metrics->isSimulated);
        $this->assertSame(14.0, $metrics->cpuLoadPercent);
        $this->assertSame(42.0, $metrics->temperatureC);
        $this->assertSame(425, $metrics->activeConnections);

        // Verify RouterOS v7 microsecond/millisecond/second latency parsing
        $this->assertSame(12.345, $provider->parseRouterOsLatencyMs('12ms345us'));
        $this->assertSame(0.85, $provider->parseRouterOsLatencyMs('850us'));
        $this->assertSame(1020.0, $provider->parseRouterOsLatencyMs('1s20ms'));
        $this->assertNull($provider->parseRouterOsLatencyMs('timeout'));
    }

    public function test_mikrotik_provider_handles_auth_failure_and_vpn_timeout_cleanly(): void
    {
        Http::preventStrayRequests();

        $router = Router::query()->firstOrFail();
        $router->driver = 'mikrotik';
        $router->is_simulated = false;
        $router->monitor_username = 'netcontrol-ro';
        $router->setMonitorPassword('BadPass');
        $router->save();

        Http::fake([
            'https://10.70.0.2/rest/system/identity' => Http::response(['error' => 401], 401),
        ]);

        $provider = app(MikroTikRouterProvider::class);
        $authStatus = $provider->getStatus($router);
        $this->assertFalse($authStatus->reachable);
        $this->assertSame('auth_failed', $authStatus->status);
        $this->assertSame('auth', $authStatus->failureLayer);

        // Simulate VPN connection timeout across failure threshold
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn () => throw new ConnectionException('Connection timed out via wg0'));

        $monitoring = app(NetworkMonitoringService::class);
        $monitoring->pollHeartbeat($router);
        $monitoring->pollHeartbeat($router);
        $monitoring->pollHeartbeat($router);

        $router->refresh();
        $this->assertSame('unreachable', $router->status);
        $this->assertSame(3, $router->consecutive_failures);
        $this->assertTrue(Alert::query()->where('event_type', 'wireguard_disconnected')->where('status', 'active')->exists());
        // Must NOT falsely trigger internet_disconnected when VPN tunnel is down
        $this->assertFalse(Alert::query()->where('event_type', 'internet_disconnected')->exists());
    }

    public function test_dhcp_lease_alone_does_not_mark_client_online_and_unmanaged_switch_stays_unsupported(): void
    {
        Http::preventStrayRequests();

        $router = Router::query()->firstOrFail();
        $router->driver = 'mikrotik';
        $router->is_simulated = false;
        $router->monitor_username = 'netcontrol-ro';
        $router->setMonitorPassword('StrongRoPass123!');
        $router->save();

        Http::fake([
            'https://10.70.0.2/rest/ip/dhcp-server/lease' => Http::response([
                ['mac-address' => '11:22:33:44:55:AA', 'address' => '192.168.88.201', 'host-name' => 'stale-lease-phone', 'status' => 'bound', 'dynamic' => 'true'],
                ['mac-address' => '11:22:33:44:55:BB', 'address' => '192.168.88.202', 'host-name' => 'active-laptop', 'status' => 'bound', 'dynamic' => 'false'],
            ], 200),
            'https://10.70.0.2/rest/ip/arp' => Http::response([
                ['mac-address' => '11:22:33:44:55:BB', 'address' => '192.168.88.202', 'interface' => 'bridge', 'complete' => 'true', 'invalid' => 'false'],
            ], 200),
            'https://10.70.0.2/rest/ping' => Http::response([['time' => '2ms']], 200),
        ]);

        $monitoring = app(NetworkMonitoringService::class);
        $monitoring->pollClientStatus($router);
        $monitoring->pollDeviceHealth($router);

        $stale = ClientDevice::query()->where('mac_address', '11:22:33:44:55:AA')->firstOrFail();
        $this->assertFalse($stale->is_online);
        $this->assertSame('dhcp_only', $stale->online_source);
        $this->assertFalse($stale->is_known);

        $active = ClientDevice::query()->where('mac_address', '11:22:33:44:55:BB')->firstOrFail();
        $this->assertTrue($active->is_online);
        $this->assertSame('arp_and_traffic', $active->online_source);

        $switch = NetworkDevice::query()->where('device_type', 'switch')->firstOrFail();
        $this->assertSame('unsupported', $switch->status);
        $this->assertNull($switch->latency_ms);
    }

    public function test_background_monitoring_jobs_execute_cleanly(): void
    {
        $router = Router::query()->firstOrFail();

        (new PollRouterHeartbeatJob($router->id))->handle(app(NetworkMonitoringService::class));
        (new PollRouterMetricsJob($router->id))->handle(app(NetworkMonitoringService::class));
        (new PollInterfaceTrafficJob($router->id))->handle(app(NetworkMonitoringService::class));
        (new PollClientStatusJob($router->id))->handle(app(NetworkMonitoringService::class));
        (new PollDeviceHealthJob($router->id))->handle(app(NetworkMonitoringService::class));

        $this->assertGreaterThan(0, $router->metrics()->count());
        $this->assertGreaterThan(0, $router->trafficSamples()->count());
    }
}
