<?php

namespace Tests\Feature;

use App\Livewire\Hotspot\HotspotDashboard;
use App\Livewire\Hotspot\VoucherProfilesManager;
use App\Livewire\Pos\CashierPos;
use App\Models\Reseller;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\Hotspot\CaptivePortalGeneratorService;
use App\Services\Hotspot\WalledGardenService;
use App\Services\Reseller\ResellerWalletService;
use App\Services\RouterOS\MockRouterProvider;
use App\Services\Voucher\VoucherGeneratorService;
use App\Services\Voucher\VoucherImportService;
use App\Services\Voucher\VoucherSalesService;
use App\Services\Voucher\VoucherSyncService;
use Carbon\CarbonImmutable;
use Database\Seeders\HotspotVoucherSeeder;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class HotspotVoucherPlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolesAndPermissionsSeeder::class,
            MockInfrastructureSeeder::class,
            HotspotVoucherSeeder::class,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
    }

    protected function cashier(): User
    {
        return User::query()->where('email', 'cashier@netcontrol.local')->firstOrFail();
    }

    protected function resellerUser(): User
    {
        return User::query()->where('email', 'reseller@netcontrol.local')->firstOrFail();
    }

    // 1 & 2. Create & Update Voucher Profile
    public function test_admin_can_create_and_update_voucher_profile(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin)
            ->test(VoucherProfilesManager::class)
            ->call('openCreate')
            ->set('name', 'Paket Malam 6 Jam')
            ->set('code', 'VC-6H-TEST')
            ->set('price_idr', 4000)
            ->set('reseller_price_idr', 3200)
            ->set('cost_price_idr', 400)
            ->set('rate_limit_download_kbps', 8000)
            ->set('rate_limit_upload_kbps', 3000)
            ->set('expiration_type', 'hybrid')
            ->set('validity_hours', 12)
            ->set('uptime_hours', 6)
            ->set('mac_binding', true)
            ->call('save');

        $profile = VoucherProfile::query()->where('code', 'VC-6H-TEST')->first();
        $this->assertNotNull($profile);
        $this->assertSame(4000, (int) $profile->price_idr);
        $this->assertTrue($profile->mac_binding);

        Livewire::actingAs($admin)
            ->test(VoucherProfilesManager::class)
            ->call('openEdit', $profile->id)
            ->set('price_idr', 4500)
            ->set('name', 'Paket Malam 6 Jam Updated')
            ->call('save');

        $profile->refresh();
        $this->assertSame(4500, (int) $profile->price_idr);
        $this->assertSame('Paket Malam 6 Jam Updated', $profile->name);
    }

    // 3, 4, 5, 6. Generate Single Voucher, 500 Batch, Username Uniqueness
    public function test_generate_single_and_500_vouchers_with_unique_usernames(): void
    {
        $generator = app(VoucherGeneratorService::class);
        $profile = VoucherProfile::query()->firstOrFail();

        $single = $generator->createSingleVoucher($profile, prefix: 'SN', codeLength: 8, charset: 'alphanumeric', passwordMode: 'random');
        $this->assertNotEmpty($single->username);
        $this->assertNotSame($single->username, $single->getPlainPassword());
        $this->assertSame('available', $single->stock_status);

        $batch = $generator->generateBatch($profile, 500, [
            'prefix' => 'B5',
            'code_length' => 10,
            'charset_type' => 'alphanumeric',
            'password_mode' => 'same_as_username',
        ], $this->superAdmin(), syncToRouter: false, forceSyncExecution: true);

        $this->assertSame('completed', $batch->status);
        $this->assertSame(500, (int) $batch->generated_count);
        $uniqueCount = Voucher::query()->where('voucher_batch_id', $batch->id)->distinct('username')->count('username');
        $this->assertSame(500, $uniqueCount);
    }

    // 7 & 8. Router Sync & Failure Retry (RouterOS v7 HTTP Fake + Mock)
    public function test_router_sync_and_retry_after_failure(): void
    {
        $generator = app(VoucherGeneratorService::class);
        $sync = app(VoucherSyncService::class);
        $profile = VoucherProfile::query()->firstOrFail();

        // Create a real-driver router pointed at fake HTTP endpoint
        $mikrotikRouter = Router::query()->create([
            'name' => 'RB750Gr3 Lab',
            'model' => 'RB750Gr3',
            'driver' => 'mikrotik',
            'host' => '10.70.0.99',
            'vpn_ip' => '10.70.0.99',
            'rest_port' => 443,
            'use_https' => true,
            'verify_ssl' => true,
            'control_username' => 'netcontrol-ctrl',
            'monitor_username' => 'netcontrol-ro',
            'status' => 'connected',
            'is_primary' => false,
        ]);
        $mikrotikRouter->setControlPassword('secret123');
        $mikrotikRouter->setMonitorPassword('secretro123');
        $mikrotikRouter->save();

        $voucher = $generator->createSingleVoucher($profile, router: $mikrotikRouter, isSimulated: false);

        // Toggle simulated router availability: offline on first attempt, online on retry
        $routerOnline = false;
        $created = false;
        Http::fake([
            'https://10.70.0.99/rest/ip/hotspot/user*' => function ($request) use (&$routerOnline, &$created, $voucher) {
                if (! $routerOnline) {
                    return Http::response(['message' => 'timeout'], 503);
                }
                if ($request->method() === 'PUT') {
                    $created = true;

                    return Http::response(['.id' => '*A1B2', 'name' => $voucher->username], 201);
                }

                return Http::response($created ? [['.id' => '*A1B2', 'name' => $voucher->username]] : [], 200);
            },
        ]);

        $failRes = $sync->syncVoucher($voucher);
        $this->assertFalse($failRes['success']);
        $this->assertSame('sync_failed', $voucher->fresh()->sync_status);

        $routerOnline = true;
        $retryRes = $sync->retryFailedSyncs(10);
        $this->assertSame(1, $retryRes['succeeded']);
        $voucher->refresh();
        $this->assertSame('synced', $voucher->sync_status);
        $this->assertSame('*A1B2', $voucher->mikrotik_user_id);
    }

    // 9, 10, 11, 12, 13. First Login, Validity Expiration, Uptime Limit, Data Quota, MAC Lock
    public function test_first_login_mac_lock_and_all_expiration_types(): void
    {
        $generator = app(VoucherGeneratorService::class);
        $sync = app(VoucherSyncService::class);
        $profile = VoucherProfile::query()->firstOrFail();

        // A. Validity + MAC Lock
        $vValidity = $generator->createSingleVoucher($profile);
        $vValidity->forceFill([
            'expiration_type' => 'validity',
            'validity_seconds' => 3600,
            'mac_binding' => true,
        ])->save();

        $loginAt = CarbonImmutable::now('UTC')->subHours(2);
        $vValidity = $sync->recordFirstLogin($vValidity, 'AA:BB:CC:00:11:22', $loginAt);
        $this->assertSame('active', $vValidity->auth_status);
        $this->assertSame('AA:BB:CC:00:11:22', $vValidity->bound_mac_address);
        $this->assertTrue($vValidity->expires_at->isPast());

        // Different MAC must be rejected
        $this->expectException(RuntimeException::class);
        try {
            $sync->recordFirstLogin($vValidity, 'FF:FF:FF:99:88:77');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('locked to MAC', $e->getMessage());

            // B. Uptime limit voucher
            $vUptime = $generator->createSingleVoucher($profile);
            $vUptime->forceFill([
                'expiration_type' => 'uptime',
                'uptime_limit_seconds' => 7200,
                'uptime_used_seconds' => 7205,
                'auth_status' => 'active',
            ])->save();

            // C. Data quota voucher
            $vQuota = $generator->createSingleVoucher($profile);
            $vQuota->forceFill([
                'expiration_type' => 'quota',
                'quota_limit_bytes' => 104857600, // 100 MB
                'bytes_in' => 60000000,
                'bytes_out' => 50000000,
                'auth_status' => 'active',
            ])->save();

            $res = $sync->enforceExpirations();
            $this->assertGreaterThanOrEqual(3, $res['expired']);
            $this->assertSame('expired', $vValidity->fresh()->auth_status);
            $this->assertSame('expired', $vUptime->fresh()->auth_status);
            $this->assertSame('expired', $vQuota->fresh()->auth_status);

            throw $e;
        }
    }

    // 14, 15, 16, 17, 18, 26. Cashier Sale, Reseller Sale, Wallet Deduction, Negative Balance Prevention, Double-Spend/Idempotency, Refund
    public function test_cashier_sale_reseller_wallet_concurrency_guard_and_refund(): void
    {
        $sales = app(VoucherSalesService::class);
        $wallets = app(ResellerWalletService::class);
        $profile = VoucherProfile::query()->where('code', 'VC-1D')->firstOrFail();

        // 14. Cashier sale
        $cashierSale = $sales->sell($profile, 2, [
            'channel' => 'cashier',
            'payment_method' => 'cash',
            'idempotency_key' => 'test-cashier-1',
        ], $this->cashier());

        $this->assertSame(2, $cashierSale->quantity);
        $this->assertSame($profile->price_idr * 2, (int) $cashierSale->gross_amount_idr);
        $this->assertCount(2, $cashierSale->items);

        // Idempotent replay does NOT double-sell
        $replay = $sales->sell($profile, 2, [
            'channel' => 'cashier',
            'payment_method' => 'cash',
            'idempotency_key' => 'test-cashier-1',
        ], $this->cashier());
        $this->assertSame($cashierSale->id, $replay->id);

        // 15 & 16. Reseller wallet deduction + commission
        $resellerUser = $this->resellerUser();
        $reseller = Reseller::query()->where('user_id', $resellerUser->id)->with('wallet')->firstOrFail();
        $initialBalance = (int) $reseller->wallet->balance_idr;

        $resellerSale = $sales->sell($profile, 1, [
            'channel' => 'reseller',
            'payment_method' => 'reseller_wallet',
            'reseller' => $reseller,
            'idempotency_key' => 'test-reseller-1',
        ], $resellerUser);

        $expectedCommission = (int) round($profile->reseller_price_idr * ($reseller->commission_percent / 100));
        $this->assertSame($initialBalance - $profile->reseller_price_idr + $expectedCommission, (int) $reseller->wallet->fresh()->balance_idr);

        // 17. Prevent negative balance beyond credit_limit_idr
        $failedOverspend = false;
        try {
            $wallets->debit($reseller, 99999999, 'voucher_purchase', 'Attempt negative balance', $resellerUser);
        } catch (RuntimeException $e) {
            $failedOverspend = str_contains($e->getMessage(), 'Insufficient reseller wallet balance');
        }
        $this->assertTrue($failedOverspend);

        // 18. Prevent double-spending via wallet idempotency key
        $balBefore = (int) $reseller->wallet->fresh()->balance_idr;
        $tx1 = $wallets->debit($reseller, 10000, 'withdrawal', 'Concurrent withdraw', $resellerUser, 'idem-w-1');
        $tx2 = $wallets->debit($reseller, 10000, 'withdrawal', 'Concurrent withdraw', $resellerUser, 'idem-w-1');
        $this->assertSame($tx1->id, $tx2->id);
        $this->assertSame($balBefore - 10000, (int) $reseller->wallet->fresh()->balance_idr);

        // 26. Refund reseller sale -> revokes voucher & refunds reseller wallet
        $balBeforeRefund = (int) $reseller->wallet->fresh()->balance_idr;
        $sales->refundSale($resellerSale, 'Pelanggan batal beli', $this->superAdmin());
        $this->assertSame('refunded', $resellerSale->fresh()->status);
        $this->assertSame('revoked', $resellerSale->items->first()->voucher->fresh()->stock_status);
        $this->assertSame($balBeforeRefund + $profile->reseller_price_idr, (int) $reseller->wallet->fresh()->balance_idr);
    }

    // 27. Strict RBAC Isolation for Cashier & Reseller
    public function test_rbac_blocks_cashier_and_reseller_from_sensitive_routes(): void
    {
        $cashier = $this->cashier();
        $reseller = $this->resellerUser();

        // Cashier can access POS & Sales, but NEVER router, payment gateways, settings, users
        $this->actingAs($cashier)->get('/pos')->assertOk();
        $this->actingAs($cashier)->get('/hotspot/sales')->assertOk();
        $this->actingAs($cashier)->get('/router')->assertForbidden();
        $this->actingAs($cashier)->get('/settings')->assertForbidden();
        $this->actingAs($cashier)->get('/settings/payment-gateways')->assertForbidden();
        $this->actingAs($cashier)->get('/users')->assertForbidden();

        // Reseller can access /reseller, but NEVER router, settings, payment gateways, or users
        $this->actingAs($reseller)->get('/reseller')->assertOk();
        $this->actingAs($reseller)->get('/router')->assertForbidden();
        $this->actingAs($reseller)->get('/settings')->assertForbidden();
        $this->actingAs($reseller)->get('/settings/payment-gateways')->assertForbidden();
        $this->actingAs($reseller)->get('/users')->assertForbidden();
    }

    // 29. Walled Garden Auto-Configure, Verify & Wildcard Protection
    public function test_walled_garden_auto_configure_verify_and_rejects_broad_wildcards(): void
    {
        $wg = app(WalledGardenService::class);
        $router = Router::query()->firstOrFail();

        $res = $wg->autoConfigure($router, $this->superAdmin());
        $this->assertGreaterThanOrEqual(1, $res['synced']);
        $this->assertSame(0, $res['failed']);

        $verify = $wg->verify($router);
        $this->assertSame($verify['total'], $verify['verified']);

        $this->expectException(\InvalidArgumentException::class);
        $wg->addDomain($router, '*');
    }

    // 30 & 31. MockRouterDriver & Multi-Router Support
    public function test_mock_router_driver_and_multi_router_isolation(): void
    {
        $mock = app(MockRouterProvider::class);
        $sync = app(VoucherSyncService::class);
        $generator = app(VoucherGeneratorService::class);
        $profile = VoucherProfile::query()->firstOrFail();

        $r1 = Router::query()->firstOrFail();
        $r2 = Router::query()->create([
            'name' => 'MikroTik Branch 2',
            'model' => 'RB750Gr3',
            'driver' => 'mock',
            'host' => '10.70.0.12',
            'vpn_ip' => '10.70.0.12',
            'rest_port' => 443,
            'use_https' => true,
            'verify_ssl' => true,
            'status' => 'simulated',
            'is_primary' => false,
        ]);

        $v1 = $generator->createSingleVoucher($profile, router: $r1);
        $v2 = $generator->createSingleVoucher($profile, router: $r2);

        $this->assertTrue($sync->syncVoucher($v1)['success']);
        $this->assertTrue($sync->syncVoucher($v2)['success']);
        $sync->recordFirstLogin($v1, 'AA:BB:CC:00:00:01');

        $this->assertNotEmpty($mock->getHotspotActiveUsers($r1));
        $bindingRes = $mock->createHotspotIpBinding($r2, 'AA:BB:CC:DD:EE:01', 'bypassed', '192.168.88.20', 'VIP');
        $this->assertTrue($bindingRes->success);
        $this->assertCount(1, $mock->getHotspotIpBindings($r2));
    }

    // Bonus: Mikhmon CSV Importer, Captive Portal ZIP & Livewire Dashboard/POS Render
    public function test_mikhmon_csv_import_captive_portal_zip_and_ui_renders(): void
    {
        $importer = app(VoucherImportService::class);
        $profile = VoucherProfile::query()->firstOrFail();

        $csv = "Username,Password,Profile,Comment\nMKH001,MKH001,{$profile->mikrotik_profile_name},old-mikhmon\nMKH001,MKH001,{$profile->mikrotik_profile_name},dup\nMKH002,pass2,{$profile->mikrotik_profile_name},ok";
        $record = $importer->importCsv($csv, 'mikhmon.csv', ['username' => 0, 'password' => 1, 'profile' => 2, 'comment' => 3], $profile);

        $this->assertSame(2, $record->imported_rows);
        $this->assertSame(1, $record->duplicate_rows);

        // Captive Portal ZIP generation
        $portalGen = app(CaptivePortalGeneratorService::class);
        $zipPath = $portalGen->createZip(['theme' => 'premium-rtrwnet', 'network_name' => '3Bersaudara WiFi']);
        $this->assertFileExists($zipPath);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertNotFalse($zip->locateName('login.html'));
        $this->assertNotFalse($zip->locateName('md5.js'));
        $zip->close();
        @unlink($zipPath);

        // Livewire pages render cleanly
        Livewire::actingAs($this->superAdmin())->test(HotspotDashboard::class)->assertOk();
        Livewire::actingAs($this->cashier())->test(CashierPos::class)->assertOk();
    }
}
