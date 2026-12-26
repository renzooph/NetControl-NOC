<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\PaymentGateway;
use App\Models\Router;
use App\Models\ServicePlan;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Services\Billing\RtrwBillingService;
use App\Services\Finance\FinancialReportService;
use App\Services\Payment\Adapters\SandboxGatewayAdapter;
use App\Services\Payment\QrisCheckoutService;
use App\Services\Voucher\VoucherSalesService;
use Database\Seeders\HotspotVoucherSeeder;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QrisPaymentAndBillingTest extends TestCase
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

    // 19, 20, 21, 22, 25, 28. QRIS Order Creation, Webhook Signature (Valid/Invalid), Duplicate Webhook Idempotency, Payment Verification, Voucher Delivery, Secure Order Lookup
    public function test_qris_full_lifecycle_webhook_security_idempotency_and_order_lookup(): void
    {
        $checkout = app(QrisCheckoutService::class);
        $sandbox = app(SandboxGatewayAdapter::class);
        $profile = VoucherProfile::query()->where('code', 'VC-1D')->firstOrFail();
        $gw = PaymentGateway::query()->where('provider', 'sandbox')->firstOrFail();

        // 19. Create Order
        $created = $checkout->createOrder($profile, 1, '081234567890', $gw, 'idem-ord-1');
        $order = $created['order'];
        $pin = $created['lookup_pin'];

        $this->assertSame('pending', $order->payment_status);
        $this->assertNotEmpty($order->qris_payload);

        // 20a. Invalid webhook signature MUST be rejected with HTTP 401
        $payload = json_encode([
            'event_id' => 'evt-1',
            'order_code' => $order->order_code,
            'amount_idr' => (int) $order->amount_idr,
            'currency' => 'IDR',
            'status' => 'paid',
        ]);

        $this->postJson('/api/v1/webhooks/payment/sandbox', json_decode($payload, true), [
            'X-Sandbox-Signature' => 'invalid-tampered-signature',
        ])->assertStatus(401);

        // 22. Tampered amount MUST be rejected with HTTP 422 even with valid signature
        $wrongAmountPayload = json_encode([
            'event_id' => 'evt-wrong-amt',
            'order_code' => $order->order_code,
            'amount_idr' => 100, // tampered nominal
            'currency' => 'IDR',
            'status' => 'paid',
        ]);
        $wrongSig = hash_hmac('sha256', $wrongAmountPayload, $sandbox->signingSecret($gw));

        $this->call('POST', '/api/v1/webhooks/payment/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $wrongSig,
        ], $wrongAmountPayload)->assertStatus(422);

        // 20b. Valid signed webhook marks order paid and fulfills voucher
        $validSig = hash_hmac('sha256', $payload, $sandbox->signingSecret($gw));
        $this->call('POST', '/api/v1/webhooks/payment/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $validSig,
        ], $payload)->assertStatus(200);

        $order->refresh()->load('items.voucher');
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('fulfilled', $order->fulfillment_status);
        $this->assertNotNull($order->items->first()->voucher);
        $this->assertSame('synced', $order->items->first()->voucher->sync_status);

        // 21. Duplicate webhook is idempotent (HTTP 200, does NOT create second voucher or sale)
        $salesCountBefore = VoucherSale::query()->count();
        $this->call('POST', '/api/v1/webhooks/payment/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $validSig,
        ], $payload)->assertStatus(200)->assertJson(['status' => 'duplicate']);
        $this->assertSame($salesCountBefore, VoucherSale::query()->count());

        // 28. Customer Order Lookup requires BOTH Order ID + valid PIN or WA (wrong secret returns null)
        $this->assertNull($checkout->lookupOrder($order->order_code, '000000'));
        $this->assertNull($checkout->lookupOrder('', '081234567890'));
        $this->assertNotNull($checkout->lookupOrder($order->order_code, $pin));
        $this->assertNotNull($checkout->lookupOrder($order->order_code, '081234567890'));

        // Public portal routes accessible
        $this->get('/buy')->assertOk();
        $this->get('/order/check')->assertOk();
    }

    // 23 & 24. Fulfillment Failure Keeps Payment Paid & Retries Safely Without Double Charging
    public function test_fulfillment_failure_preserves_paid_status_and_retries_cleanly(): void
    {
        $checkout = app(QrisCheckoutService::class);
        $profile = VoucherProfile::query()->where('code', 'VC-1D')->firstOrFail();
        $gw = PaymentGateway::query()->where('provider', 'sandbox')->firstOrFail();

        $mikrotikRouter = Router::query()->create([
            'name' => 'RB750Gr3 Retry Test',
            'model' => 'RB750Gr3',
            'driver' => 'mikrotik',
            'host' => '10.70.0.88',
            'vpn_ip' => '10.70.0.88',
            'rest_port' => 443,
            'use_https' => true,
            'verify_ssl' => true,
            'control_username' => 'ctrl',
            'monitor_username' => 'ro',
            'status' => 'connected',
            'is_primary' => false,
        ]);
        $mikrotikRouter->setControlPassword('pass');
        $mikrotikRouter->setMonitorPassword('passro');
        $mikrotikRouter->save();

        $created = $checkout->createOrder($profile, 1, null, $gw, 'idem-retry-1', $mikrotikRouter);
        /** @var VoucherOrder $order */
        $order = $created['order'];
        $order->forceFill(['payment_status' => 'paid', 'paid_at' => now()->utc()])->save();

        // Simulate MikroTik outage during first fulfillment, then recovery on retry
        $routerOnline = false;
        $created = false;
        Http::fake([
            'https://10.70.0.88/rest/ip/hotspot/user*' => function ($request) use (&$routerOnline, &$created) {
                if (! $routerOnline) {
                    return Http::response(['error' => 'offline'], 503);
                }
                if ($request->method() === 'PUT') {
                    $created = true;

                    return Http::response(['.id' => '*FF11'], 201);
                }

                return Http::response($created ? [['.id' => '*FF11']] : [], 200);
            },
        ]);

        $failed = $checkout->fulfillOrder($order);
        $this->assertSame('paid', $failed->payment_status); // Payment NEVER lost!
        $this->assertSame('failed', $failed->fulfillment_status);
        $this->assertSame(0, VoucherSale::query()->where('voucher_order_id', $order->id)->count());

        // Router recovers -> retry succeeds using SAME order & voucher without double-billing
        $routerOnline = true;
        $recovered = $checkout->fulfillOrder($failed);
        $this->assertSame('fulfilled', $recovered->fulfillment_status);
        $this->assertSame(1, VoucherSale::query()->where('voucher_order_id', $order->id)->count());
    }

    // 32. Financial Report Calculations & Strict Segregation of Simulated vs Production Revenue
    public function test_financial_report_separates_gross_net_profit_and_excludes_simulated_from_production(): void
    {
        $sales = app(VoucherSalesService::class);
        $reports = app(FinancialReportService::class);
        $profile = VoucherProfile::query()->where('code', 'VC-3D')->firstOrFail();

        // 1 Production sale: Gross 10,000, Cost 1,000, Fee 500, Discount 500 -> Net 8,000
        $sales->sell($profile, 1, [
            'channel' => 'admin',
            'payment_method' => 'cash',
            'gateway_fee_idr' => 500,
            'discount_idr' => 500,
            'is_simulated' => false,
            'sync_to_router' => false,
        ], $this->superAdmin());

        // 1 Sandbox/Simulated sale: Gross 10,000 (must NOT enter production report!)
        $sales->sell($profile, 1, [
            'channel' => 'qris',
            'payment_method' => 'qris_auto',
            'is_simulated' => true,
            'sync_to_router' => false,
        ]);

        $prodReport = $reports->buildProfitReport(['include_simulated' => false]);
        $expectedCost = (int) $profile->cost_price_idr;
        $this->assertSame(10000, $prodReport['gross_revenue_idr']);
        $this->assertSame($expectedCost, $prodReport['cost_amount_idr']);
        $this->assertSame(500, $prodReport['gateway_fee_idr']);
        $this->assertSame(500, $prodReport['discount_idr']);
        $this->assertSame(10000 - $expectedCost - 500 - 500, $prodReport['net_profit_idr']);

        $allReport = $reports->buildProfitReport(['include_simulated' => true]);
        $this->assertSame(20000, $allReport['gross_revenue_idr']);

        $recon = $reports->buildReconciliationReport();
        $this->assertArrayHasKey('healthy', $recon);
    }

    // Bonus: RT/RW Net Monthly PPPoE Subscription, Invoice, Overdue Auto-Isolation & Reactivation
    public function test_rtrwnet_pppoe_subscription_overdue_isolation_and_reactivation_on_payment(): void
    {
        $billing = app(RtrwBillingService::class);
        $client = Client::query()->firstOrFail();
        $plan = ServicePlan::query()->where('service_type', 'pppoe')->firstOrFail();

        $sub = $billing->createSubscription($client, $plan, [
            'service_type' => 'pppoe',
            'username' => 'pppoe-budi01',
            'password' => 'secretpppoe',
            'due_day' => 5,
        ], $this->superAdmin());

        $this->assertSame('active', $sub->status);
        $this->assertNotNull($sub->mikrotik_secret_id);

        $inv = $billing->generateInvoice($sub, '2026-11');
        $inv->forceFill(['due_date' => now()->subDays(5)->toDateString()])->save();

        // Scheduler enforces overdue isolation
        $result = $billing->enforceOverdueIsolations();
        $this->assertGreaterThanOrEqual(1, $result['isolated']);
        $this->assertSame('isolated', $sub->fresh()->status);
        $this->assertSame('overdue', $inv->fresh()->status);

        // Recording payment automatically reactivates customer
        $billing->markInvoicePaid($inv->fresh(), 'bank_transfer', $this->superAdmin());
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('active', $sub->fresh()->status);
    }
}
