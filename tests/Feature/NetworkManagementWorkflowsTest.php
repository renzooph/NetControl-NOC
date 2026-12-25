<?php

namespace Tests\Feature;

use App\Domain\Bandwidth\BandwidthPreviewGenerator;
use App\Livewire\Backups\BackupsManager;
use App\Livewire\Bandwidth\BandwidthManager;
use App\Livewire\Network\ClientsManager;
use App\Livewire\Router\RouterManagement;
use App\Models\BandwidthPolicy;
use App\Models\Client;
use App\Models\RemoteAction;
use App\Models\Router;
use App\Models\RouterBackup;
use App\Models\User;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class NetworkManagementWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MockInfrastructureSeeder::class);
    }

    public function test_client_and_device_management_and_suspend_restore_workflow(): void
    {
        $admin = User::query()->where('email', 'netadmin@netcontrol.local')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(ClientsManager::class)
            ->call('openCreateClient')
            ->set('clientName', 'Rina Wijaya')
            ->set('clientPriority', 'high')
            ->call('saveClient');

        $client = Client::query()->where('name', 'Rina Wijaya')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(ClientsManager::class)
            ->call('openAddDevice', $client->id)
            ->set('deviceName', 'Rina MacBook')
            ->set('deviceMac', 'AA:BB:CC:11:22:33')
            ->set('deviceIp', '192.168.88.155')
            ->set('deviceType', 'laptop')
            ->set('deviceConnectionType', 'wifi')
            ->call('saveDevice');

        $this->assertDatabaseHas('client_devices', [
            'client_id' => $client->id,
            'mac_address' => 'AA:BB:CC:11:22:33',
            'ip_address' => '192.168.88.155',
        ]);

        Livewire::actingAs($admin)
            ->test(ClientsManager::class)
            ->call('promptSuspend', $client->id)
            ->set('suspendReason', 'Bandwidth abuse check')
            ->call('confirmSuspend');

        $this->assertSame('suspended', $client->refresh()->status);
        $this->assertDatabaseHas('remote_actions', ['action_type' => 'suspend_client']);

        Livewire::actingAs($admin)
            ->test(ClientsManager::class)
            ->call('restoreClient', $client->id);

        $this->assertSame('active', $client->refresh()->status);
    }

    public function test_bandwidth_preview_detects_overlapping_targets_and_generates_per_user_group_queue(): void
    {
        $router = Router::query()->firstOrFail();
        $policy = BandwidthPolicy::query()->where('scope', 'per_user')->firstOrFail();
        $existingClient = Client::query()->where('slug', 'renzo-admin')->firstOrFail();

        $generator = app(BandwidthPreviewGenerator::class);

        // Renzo already has an active seeded assignment -> overlap MUST be rejected!
        $conflict = $generator->generate($policy, $router, $existingClient);
        $this->assertFalse($conflict['valid']);
        $this->assertNotEmpty($conflict['errors']);
        $this->assertStringContainsString('FastTrack', implode(' ', $conflict['warnings']));

        // A new client with 2 devices should generate a valid grouped queue preview
        $freshClient = Client::query()->create(['name' => 'Test Resident', 'slug' => 'test-resident', 'status' => 'active', 'priority' => 'normal']);
        $freshClient->devices()->create(['router_id' => $router->id, 'name' => 'Phone', 'mac_address' => '00:11:22:33:44:01', 'ip_address' => '192.168.88.210', 'is_known' => true]);
        $freshClient->devices()->create(['router_id' => $router->id, 'name' => 'Laptop', 'mac_address' => '00:11:22:33:44:02', 'ip_address' => '192.168.88.211', 'is_known' => true]);

        $preview = $generator->generate($policy, $router, $freshClient);
        $this->assertTrue($preview['valid']);
        $this->assertCount(2, $preview['targets']);
        $this->assertStringContainsString('192.168.88.210/32,192.168.88.211/32', $preview['cli_preview']);

        // Apply via Livewire
        $admin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
        Livewire::actingAs($admin)
            ->test(BandwidthManager::class)
            ->set('assignPolicyId', $policy->id)
            ->set('assignClientId', $freshClient->id)
            ->call('generatePreview')
            ->call('applyAssignment');

        $this->assertDatabaseHas('bandwidth_assignments', [
            'client_id' => $freshClient->id,
            'router_queue_name' => 'nc-user-test-resident',
        ]);
    }

    public function test_router_credentials_are_encrypted_and_reboot_executes_verification_workflow(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();

        Livewire::actingAs($superAdmin)
            ->test(RouterManagement::class)
            ->set('monitorPassword', 'SuperSecretRoPass99!')
            ->set('controlPassword', 'SuperSecretCtrlPass99!')
            ->call('saveConnectionConfig')
            ->call('testConnection')
            ->call('confirmReboot');

        $router = Router::query()->firstOrFail();
        $this->assertNotSame('SuperSecretRoPass99!', $router->monitor_password_encrypted);
        $this->assertSame('SuperSecretRoPass99!', $router->getMonitorPassword());
        $this->assertSame('SuperSecretCtrlPass99!', $router->getControlPassword());

        $rebootAction = RemoteAction::query()->where('action_type', 'reboot')->latest()->firstOrFail();
        $this->assertSame('verified', $rebootAction->verification_status);
        $this->assertNotNull($rebootAction->confirmed_at);
    }

    public function test_sanitized_backup_and_super_admin_restore_with_pre_restore_snapshot(): void
    {
        Storage::fake('local');
        $superAdmin = User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
        $netAdmin = User::query()->where('email', 'netadmin@netcontrol.local')->firstOrFail();

        Livewire::actingAs($netAdmin)
            ->test(BackupsManager::class)
            ->set('backupNotes', 'Pre-change backup')
            ->call('createManualBackup');

        $backup = RouterBackup::query()->where('notes', 'Pre-change backup')->firstOrFail();
        $this->assertFalse($backup->contains_secrets);
        $this->assertNotEmpty($backup->checksum_sha256);
        Storage::disk('local')->assertExists($backup->storage_path);

        // Network Admin cannot restore (Super Admin only)
        Livewire::actingAs($netAdmin)
            ->test(BackupsManager::class)
            ->call('promptRestore', $backup->id)
            ->assertForbidden();

        // Super Admin restore creates mandatory pre_restore snapshot automatically
        Livewire::actingAs($superAdmin)
            ->test(BackupsManager::class)
            ->call('promptRestore', $backup->id)
            ->call('confirmRestore');

        $this->assertDatabaseHas('router_backups', ['backup_type' => 'pre_restore']);
        $this->assertDatabaseHas('remote_actions', ['action_type' => 'restore', 'verification_status' => 'verified']);
    }
}
