<?php

namespace Tests\Feature;

use App\Livewire\Network\ClientsManager;
use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\User;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MockInfrastructureSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        // Root domain serves TRINET public landing page; /admin and NOC routes require login
        $this->get('/')->assertOk()->assertSee('TRINET');
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/clients')->assertRedirect('/login');
        $this->get('/router')->assertRedirect('/login');
    }

    public function test_super_admin_can_login_and_logout_with_audit_and_login_logs(): void
    {
        $response = $this->post('/login', [
            'email' => 'superadmin@netcontrol.local',
            'password' => 'NetControl#2026!',
        ]);

        $response->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('login_logs', [
            'email' => 'superadmin@netcontrol.local',
            'status' => 'success',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login',
            'module' => 'auth',
        ]);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('login_logs', [
            'email' => 'superadmin@netcontrol.local',
            'status' => 'logout',
        ]);
    }

    public function test_login_rate_limiting_blocks_excessive_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'superadmin@netcontrol.local',
                'password' => 'WrongPassword123',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => 'superadmin@netcontrol.local',
            'password' => 'WrongPassword123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(LoginLog::query()->where('status', 'locked')->exists());
    }

    public function test_deactivated_user_cannot_access_protected_routes(): void
    {
        $viewer = User::query()->where('email', 'viewer@netcontrol.local')->firstOrFail();
        $viewer->update(['is_active' => false]);

        $this->actingAs($viewer)
            ->get('/admin')
            ->assertRedirect('/login');
    }

    public function test_rbac_enforces_super_admin_network_admin_and_viewer_boundaries(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
        $netAdmin = User::query()->where('email', 'netadmin@netcontrol.local')->firstOrFail();
        $viewer = User::query()->where('email', 'viewer@netcontrol.local')->firstOrFail();

        // Super Admin accesses every route
        foreach (['/admin', '/family', '/qos', '/clients', '/devices', '/bandwidth', '/topology', '/live-traffic', '/analytics', '/alerts', '/events', '/router', '/remote-actions', '/backups', '/users', '/settings', '/audit-logs'] as $uri) {
            $this->actingAs($superAdmin)->get($uri)->assertOk();
        }

        // Network Admin accesses operational routes, denied on Super Admin system routes
        $this->actingAs($netAdmin)->get('/clients')->assertOk();
        $this->actingAs($netAdmin)->get('/bandwidth')->assertOk();
        $this->actingAs($netAdmin)->get('/router')->assertOk();
        $this->actingAs($netAdmin)->get('/users')->assertForbidden();
        $this->actingAs($netAdmin)->get('/settings')->assertForbidden();

        // Denial is logged to audit_logs
        $this->assertTrue(AuditLog::query()->where('action', 'authorization.denied')->where('status', 'denied')->exists());

        // Viewer has read-only access and cannot mutate clients via Livewire
        $this->actingAs($viewer)->get('/admin')->assertOk();
        $this->actingAs($viewer)->get('/analytics')->assertOk();
        $this->actingAs($viewer)->get('/audit-logs')->assertForbidden();

        Livewire::actingAs($viewer)
            ->test(ClientsManager::class)
            ->call('openCreateClient')
            ->assertForbidden();
    }

    public function test_dashboard_explicitly_displays_simulation_mode_indicator(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Demo / Simulation Mode')
            ->assertSee('Simulated Data');
    }
}
