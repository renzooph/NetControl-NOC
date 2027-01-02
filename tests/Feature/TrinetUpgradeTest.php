<?php

namespace Tests\Feature;

use App\Livewire\Family\FamilyMembersManager;
use App\Livewire\Portal\MemberPortal;
use App\Livewire\QoS\AntiLagQosCenter;
use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\VoucherProfile;
use App\Services\Family\FamilyBillingService;
use App\Services\QoS\AntiLagQosService;
use App\Services\Voucher\VoucherGeneratorService;
use App\Support\Formatters;
use Database\Seeders\HotspotVoucherSeeder;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TrinetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrinetUpgradeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolesAndPermissionsSeeder::class,
            MockInfrastructureSeeder::class,
            HotspotVoucherSeeder::class,
            TrinetSeeder::class,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
    }

    public function test_trinet_public_kyc_pages_storefront_member_and_captive_portal_render_without_login(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('TRINET')
            ->assertSee('TRINET Home Family')
            ->assertSee('Jalur Fiber 300 Mbps')
            ->assertSee('Sinyal Rata & Anti-Lag')
            ->assertSee('Bayar QRIS Langsung Aktif')
            ->assertSee('Admin Warga Sendiri')
            ->assertSee('Satu Kode untuk Semua Perangkat di Rumah')
            ->assertSee('Nyaman untuk 3–5 perangkat sekaligus')
            ->assertSee('Pas untuk keluarga kecil atau kos. Lancar dipakai belajar online, scrolling, dan nonton video HD.')
            ->assertSee('Langsung Online dalam 3 Langkah')
            ->assertSee('Sering Ditanyakan')
            ->assertSee('Area Layanan:')
            ->assertDontSee('Backbone')
            ->assertDontSee('backbone')
            ->assertDontSee('CAKE & FQ-CoDel')
            ->assertDontSee('CAKE Anti-Lag')
            ->assertDontSee('bufferbloat')
            ->assertDontSee('MAC Cookie')
            ->assertDontSee('Soft-Isolir')
            ->assertDontSee('NOC Controller Login');

        $this->get('/paket')
            ->assertOk()
            ->assertSee('TRINET Home Lite')
            ->assertDontSee('CAKE Anti-Lag')
            ->assertDontSee('NOC Controller Login');
        $this->get('/tentang')->assertOk()->assertSee('TRINET');
        $this->get('/syarat-ketentuan')->assertOk()->assertSee('Syarat');
        $this->get('/kebijakan-privasi')->assertOk()->assertSee('Privasi');
        $this->get('/kebijakan-pengembalian')->assertOk()->assertSee('Refund');
        $this->get('/voucher')->assertOk()->assertSee('Beli Voucher Wi-Fi Instan');
        $this->get('/cek-pesanan')->assertOk()->assertSee('Cek Pesanan Voucher');
        $this->get('/member')->assertOk()->assertSee('Portal Member Keluarga');
        $this->get('/captive-portal')->assertOk()->assertSee('login.trinet.web.id');

        // Login route remains directly accessible even though removed from public footer
        $this->get('/login')->assertOk();

        // Subdomain noc.trinet.web.id redirects root to /admin
        $this->get('http://noc.trinet.web.id/')->assertRedirect(route('dashboard'));
    }

    public function test_strict_mbps_standardization_never_outputs_kbps(): void
    {
        $this->assertSame('0.12 Mbps', Formatters::formatSpeedMbps(120_000));
        $this->assertSame('0.12 Mbps', Formatters::rate(120_000));
        $this->assertSame('45.80 Mbps', Formatters::rate(45_800_000));
        $this->assertSame('300.00 Mbps', Formatters::rate(300_000_000));

        $profile = VoucherProfile::query()->firstOrFail();
        $this->assertStringContainsString('Mbps', $profile->speedLabel());
        $this->assertStringNotContainsString('k /', $profile->speedLabel());
    }

    public function test_family_member_tempo_billing_soft_isolation_and_payment_restoration(): void
    {
        $billing = app(FamilyBillingService::class);
        $this->assertGreaterThanOrEqual(8, FamilyMember::query()->count());

        // Set a family member past grace period -> daily cycle isolates with soft_throttle (1 Mbps)
        $member = FamilyMember::query()->where('access_code', 'KEL-BUDI')->firstOrFail();
        $member->forceFill([
            'status' => 'active',
            'grace_period_days' => 3,
            'next_due_date' => now('Asia/Jakarta')->subDays(5)->toDateString(),
        ])->save();

        $cycle = $billing->runDailyBillingCycle();
        $this->assertGreaterThanOrEqual(1, $cycle['isolated']);

        $member->refresh();
        $this->assertSame('isolated', $member->status);
        $this->assertSame('trinet-isolir', $member->effectiveProfileName());

        // 1-click Mark Paid restores active status, normal profile, and advances next_due_date +1 month
        $invoice = FamilyInvoice::query()->where('family_member_id', $member->id)->latest('id')->firstOrFail();
        $billing->markInvoicePaid($invoice, 'cash', $this->superAdmin());

        $member->refresh();
        $this->assertSame('active', $member->status);
        $this->assertNotSame('trinet-isolir', $member->effectiveProfileName());
        $this->assertSame('paid', $invoice->fresh()->status);

        // Livewire Manager & Member Portal render cleanly
        Livewire::actingAs($this->superAdmin())->test(FamilyMembersManager::class)->assertOk()->assertSee('KEL-BUDI');
        Livewire::test(MemberPortal::class)
            ->set('identifier', 'KEL-BUDI')
            ->call('signIn')
            ->assertSee('Keluarga Pak Budi')
            ->assertSee('Mbps');
    }

    public function test_custom_manual_voucher_creator_and_antilag_cake_qos(): void
    {
        $gen = app(VoucherGeneratorService::class);
        $v = $gen->createCustomManualVoucher([
            'username' => 'TAMU-BU-ANI',
            'price_idr' => 15000,
            'custom_download_mbps' => 12.5,
            'custom_upload_mbps' => 6.0,
            'shared_users' => 3,
            'expires_at' => now('Asia/Jakarta')->addDays(7)->toDateString(),
            'sync_to_router' => true,
        ], $this->superAdmin());

        $this->assertTrue($v->is_custom_manual);
        $this->assertSame('TAMU-BU-ANI', $v->username);
        $this->assertSame(3, (int) $v->shared_users);
        $this->assertSame('synced', $v->sync_status);

        // Anti-Lag CAKE QoS Planner & Script Generator
        $qos = app(AntiLagQosService::class);
        $plan = $qos->calculatePlan(300, 300, 88);
        $this->assertSame(264.0, $plan['cake_download_mbps']);
        $script = $qos->generateRouterOsV7Script(null, 300, 300, 88, 'diffserv4');
        $this->assertStringContainsString('trinet-cake-down', $script);
        $this->assertStringContainsString('cake-flowmode=triple-isolate', $script);
        $this->assertStringContainsString('cake-ack-filter=filter', $script);
        $this->assertStringContainsString('trinet-isolir', $script);

        Livewire::actingAs($this->superAdmin())->test(AntiLagQosCenter::class)->assertOk()->assertSee('trinet-cake-down');
    }

    public function test_mobile_api_v1_and_duitku_doku_signed_family_invoice_webhooks(): void
    {
        // Public packages JSON
        $this->getJson('/api/v1/public/packages')
            ->assertOk()
            ->assertJsonPath('brand.name', 'TRINET')
            ->assertJsonStructure(['family_packages', 'voucher_packages']);

        // Member auth & status via Bearer token
        $auth = $this->postJson('/api/v1/member/auth', ['identifier' => 'KEL-BUDI'])
            ->assertOk()
            ->assertJsonStructure(['token', 'member']);

        $token = $auth->json('token');
        $this->withToken($token)
            ->getJson('/api/v1/member/status')
            ->assertOk()
            ->assertJsonPath('member.access_code', 'KEL-BUDI');

        // Configure Duitku test secret & settle a FamilyInvoice via signed webhook
        $duitku = PaymentGateway::query()->where('provider', 'duitku')->firstOrFail();
        $duitku->forceFill(['merchant_id' => 'DS99999', 'is_active' => true, 'is_configured' => true]);
        $duitku->setCredentials(['api_key' => 'duitku-secret-key']);
        $duitku->save();

        $member = FamilyMember::query()->where('access_code', 'KEL-DEWI')->firstOrFail();
        $inv = app(FamilyBillingService::class)->generateInvoice($member, '2026-12');

        // Invalid signature rejected with 401
        $this->postJson('/api/v1/webhooks/duitku', [
            'merchantCode' => 'DS99999',
            'amount' => (string) $inv->amount_idr,
            'merchantOrderId' => $inv->invoice_number,
            'resultCode' => '00',
            'reference' => 'DTK-REF-01',
            'signature' => 'bad-signature',
        ])->assertStatus(401);

        // Valid Duitku MD5 signature settles invoice & restores isolated family member!
        $validSig = md5('DS99999'.$inv->amount_idr.$inv->invoice_number.'duitku-secret-key');
        $this->postJson('/api/v1/webhooks/duitku', [
            'merchantCode' => 'DS99999',
            'amount' => (string) $inv->amount_idr,
            'merchantOrderId' => $inv->invoice_number,
            'resultCode' => '00',
            'reference' => 'DTK-REF-01',
            'signature' => $validSig,
        ])->assertStatus(200);

        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('active', $member->fresh()->status);
    }
}
