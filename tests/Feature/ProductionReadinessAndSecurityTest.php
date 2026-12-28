<?php

namespace Tests\Feature;

use App\Livewire\Bandwidth\BandwidthManager;
use App\Livewire\Router\RouterManagement;
use App\Livewire\System\ProfileSecurity;
use App\Livewire\System\SettingsManager;
use App\Models\Alert;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\User;
use App\Services\Security\TotpService;
use App\Services\Settings\NetworkSettingsService;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionReadinessAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MockInfrastructureSeeder::class);
    }

    public function test_login_page_is_minimalist_and_leaks_zero_stack_or_credential_info(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertSee('TRINET NOC')
            ->assertSee('you@domain.com')
            ->assertSee('Forgot password?')
            ->assertSee('Keep me signed in')
            ->assertSee('Sign In')
            ->assertDontSee('DRIVER:')
            ->assertDontSee('WireGuard Private VPN')
            ->assertDontSee('Welcome back')
            ->assertDontSee('Centralized Home Network Operations Center')
            ->assertDontSee('admin@netcontrol.local')
            ->assertDontSee('NetControl#2026!');

        // Verify hardened security headers
        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotEmpty($response->headers->get('Content-Security-Policy'));
    }

    public function test_login_honeypot_and_cloudflare_real_ip_rate_limiting_and_lockout(): void
    {
        // Honeypot blocks bot submissions immediately
        $this->post('/login', [
            'email' => 'superadmin@netcontrol.local',
            'password' => 'NetControl#2026!',
            'website' => 'https://spam-bot.example',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.bot_blocked', 'status' => 'denied']);

        // Cloudflare Tunnel CF-Connecting-IP resolves real attacker IP (203.0.113.77) behind trusted proxy 127.0.0.1
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->withHeaders(['CF-Connecting-IP' => '203.0.113.77'])
                ->post('/login', [
                    'email' => 'superadmin@netcontrol.local',
                    'password' => 'WrongPass123!',
                ])
                ->assertSessionHasErrors('email');
        }

        // 6th attempt from same real attacker IP triggers lockout & logs real attacker IP (not 127.0.0.1)
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '203.0.113.77'])
            ->post('/login', [
                'email' => 'superadmin@netcontrol.local',
                'password' => 'NetControl#2026!',
            ])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('login_logs', [
            'email' => 'superadmin@netcontrol.local',
            'ip_address' => '203.0.113.77',
            'status' => 'locked',
        ]);
        $this->assertTrue(Alert::query()->where('event_type', 'brute_force_detected')->exists());
    }

    public function test_totp_two_factor_authentication_setup_and_login_challenge(): void
    {
        $admin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
        $totp = app(TotpService::class);

        $component = Livewire::actingAs($admin)
            ->test(ProfileSecurity::class)
            ->call('startTwoFactorSetup');

        $secret = $component->get('pendingSecret');
        $this->assertNotEmpty($secret);

        $validCode = $totp->currentCode($secret);

        $component->set('confirmationCode', $validCode)
            ->call('confirmTwoFactor')
            ->assertHasNoErrors();

        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.2fa_enabled']);

        // Sign out and verify login redirects to /two-factor-challenge
        $this->post('/logout');

        $this->post('/login', [
            'email' => 'superadmin@netcontrol.local',
            'password' => 'NetControl#2026!',
        ])->assertRedirect('/two-factor-challenge');

        $this->assertGuest();

        // Complete 2FA challenge with valid TOTP code
        $this->post('/two-factor-challenge', [
            'code' => $totp->currentCode($secret),
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_dynamic_isp_ceiling_updates_recalculate_parent_queue_ratios(): void
    {
        $admin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(BandwidthManager::class)
            ->call('openIspModal')
            ->set('ispName', 'Biznet Home 500')
            ->set('ispDownloadMbps', 500)
            ->set('ispUploadMbps', '250')
            ->set('parentQueueRatio', 90)
            ->call('saveIspCapacity')
            ->assertHasNoErrors();

        $settings = app(NetworkSettingsService::class);
        $this->assertSame('Biznet Home 500', $settings->ispName());
        $this->assertSame(500.0, $settings->ispDownloadMbps());
        $this->assertSame(250.0, $settings->ispUploadMbps());
        $this->assertSame(450.0, $settings->recommendedParentDownloadMbps());
        $this->assertSame(225.0, $settings->recommendedParentUploadMbps());

        // Bandwidth page displays dynamic values without hardcoded 300/285
        $this->actingAs($admin)
            ->get('/bandwidth')
            ->assertOk()
            ->assertSee('Biznet Home 500')
            ->assertSee('500 Mbps')
            ->assertSee('450 Mbps');
    }

    public function test_simulation_mode_off_renders_clean_empty_states_and_purge_clears_demo_data(): void
    {
        $admin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();

        // Switch Simulation Mode OFF
        app(NetworkSettingsService::class)->setSimulationMode(false, $admin->id);

        // Overview must show clean No Router Connected empty state — zero fake telemetry/devices
        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('No Router Connected')
            ->assertSee('Configure MikroTik Router')
            ->assertDontSee('SIMULATED')
            ->assertDontSee('Totolink AC1200')
            ->assertDontSee('Gigabit Switch');

        // Live Traffic & Topology also show clean empty states
        $this->actingAs($admin)->get('/live-traffic')->assertOk()->assertSee('No Router Connected');
        $this->actingAs($admin)->get('/topology')->assertOk()->assertSee('No Router Connected');

        // Purge Demo Data removes seeded mock records while keeping admin users intact
        Livewire::actingAs($admin)
            ->test(SettingsManager::class)
            ->call('confirmPurgeDemoData');

        $this->assertSame(0, Client::query()->where('is_simulated', true)->count());
        $this->assertSame(0, ClientDevice::query()->where('is_simulated', true)->count());
        $this->assertSame(0, Alert::query()->where('is_simulated', true)->count());
        $this->assertDatabaseHas('users', ['email' => 'superadmin@netcontrol.local']);
    }

    public function test_mikrotik_auto_detect_wizard_populates_board_name_and_interfaces(): void
    {
        Http::preventStrayRequests();
        $admin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();

        Http::fake([
            'https://10.70.0.2/rest/system/identity' => Http::response(['name' => 'OFFICE-RB750'], 200),
            'https://10.70.0.2/rest/system/resource' => Http::response([
                'version' => '7.16.2 (stable)',
                'board-name' => 'RB750Gr3',
                'architecture-name' => 'mmips',
                'uptime' => '5d2h10m',
            ], 200),
            'https://10.70.0.2/rest/interface' => Http::response([
                ['name' => 'pppoe-out1', 'type' => 'pppoe-out', 'running' => 'true', 'disabled' => 'false'],
                ['name' => 'bridge-lan', 'type' => 'bridge', 'running' => 'true', 'disabled' => 'false'],
            ], 200),
            'https://10.70.0.2/rest/interface/monitor-traffic' => Http::response([
                ['rx-bits-per-second' => '10000000', 'tx-bits-per-second' => '2000000'],
            ], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(RouterManagement::class)
            ->set('driver', 'mikrotik')
            ->set('host', '10.70.0.2')
            ->set('vpnIp', '10.70.0.2')
            ->set('monitorUsername', 'netcontrol-ro')
            ->set('monitorPassword', 'StrongRoPass123!')
            ->call('testAndAutoDetect')
            ->assertSet('routerModel', 'RB750Gr3')
            ->call('mapDetectedInterface', 'wan', 'pppoe-out1')
            ->call('mapDetectedInterface', 'lan', 'bridge-lan')
            ->assertSet('wanInterface', 'pppoe-out1')
            ->assertSet('lanInterface', 'bridge-lan');
    }
}
