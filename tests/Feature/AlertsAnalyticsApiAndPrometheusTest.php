<?php

namespace Tests\Feature;

use App\Domain\Alerts\AlertEvaluationService;
use App\Models\Alert;
use App\Models\NotificationChannel;
use App\Models\NotificationLog;
use App\Models\Router;
use App\Models\User;
use App\Services\Analytics\NetworkAnalyticsService;
use App\Services\Security\AuditLogger;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertsAnalyticsApiAndPrometheusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MockInfrastructureSeeder::class);
    }

    public function test_alert_deduplication_cooldown_telegram_delivery_and_recovery_notification(): void
    {
        Http::fake([
            'https://api.telegram.org/bot*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        $channel = NotificationChannel::query()->where('type', 'telegram')->firstOrFail();
        $channel->setConfig(['bot_token' => '123456:TEST_TOKEN', 'chat_id' => '-100999888']);
        $channel->update(['is_enabled' => true, 'min_severity' => 'warning', 'notify_on_recovery' => true]);

        $router = Router::query()->firstOrFail();
        $alerts = app(AlertEvaluationService::class);

        // Trigger twice within cooldown -> deduplicated into 1 alert, 1 Telegram message
        $first = $alerts->trigger('high_cpu_usage', 'cpu-test-key', 'High CPU', 'CPU at 89%', 'warning', $router);
        $second = $alerts->trigger('high_cpu_usage', 'cpu-test-key', 'High CPU', 'CPU at 91%', 'warning', $router);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(2, $second->occurrence_count);
        $this->assertSame(1, NotificationLog::query()->where('alert_id', $first->id)->where('status', 'sent')->count());

        // Resolve alert -> triggers recovery notification
        $resolved = $alerts->resolve('cpu-test-key', 'CPU dropped to 24%');
        $this->assertSame('resolved', $resolved->status);
        $this->assertSame(2, NotificationLog::query()->where('alert_id', $first->id)->where('status', 'sent')->count());
        $this->assertDatabaseHas('notification_logs', ['alert_id' => $first->id, 'event_type' => 'recovery', 'status' => 'sent']);
    }

    public function test_analytics_separates_volume_and_rate_and_reports_accounting_source(): void
    {
        $router = Router::query()->firstOrFail();
        $analytics = app(NetworkAnalyticsService::class);

        $summary = $analytics->summaryForRange($router, 'last_7_days');
        $this->assertTrue($summary['is_simulated']);
        $this->assertSame('simulated', $summary['accounting_source']);
        $this->assertGreaterThan(0, $summary['totals']['download_bytes']);
        $this->assertGreaterThan(0, $summary['totals']['peak_download_bps']);
        $this->assertNotEmpty($summary['per_user']);
    }

    public function test_rest_api_enforces_sanctum_and_rbac_and_prometheus_enforces_bearer_token(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->getJson('/api/v1/status')->assertUnauthorized();

        $viewer = User::query()->where('email', 'viewer@netcontrol.local')->firstOrFail();
        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/status')
            ->assertOk()
            ->assertJsonPath('data_mode', 'simulated')
            ->assertJsonPath('hardware_connected', false);

        // Viewer cannot trigger poll
        $this->postJson('/api/v1/monitoring/poll')->assertForbidden();

        // Network Admin can trigger poll
        $netAdmin = User::query()->where('email', 'netadmin@netcontrol.local')->firstOrFail();
        Sanctum::actingAs($netAdmin);
        $this->postJson('/api/v1/monitoring/poll')->assertOk();

        // Prometheus /metrics requires valid Bearer token
        config(['netcontrol.prometheus.bearer_token' => 'secret-scrape-token']);
        $this->get('/metrics')->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Bearer secret-scrape-token'])
            ->get('/metrics')
            ->assertOk()
            ->assertSee('netcontrol_router_up')
            ->assertSee('netcontrol_router_simulated');
    }

    public function test_audit_logger_automatically_redacts_secrets(): void
    {
        $audit = app(AuditLogger::class);
        $log = $audit->log('test.redaction', 'security', 'Testing secret redaction', null, null, [
            'username' => 'netcontrol-ro',
            'password' => 'PlaintextSecret!',
            'bot_token' => '1234:ABC',
        ]);

        $this->assertSame('netcontrol-ro', $log->new_values['username']);
        $this->assertSame('[REDACTED]', $log->new_values['password']);
        $this->assertSame('[REDACTED]', $log->new_values['bot_token']);
    }
}
