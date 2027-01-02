<?php

namespace Tests\Feature;

use App\Livewire\Portal\BuyVoucher;
use App\Livewire\Portal\MemberPortal;
use App\Livewire\Settings\PaymentGatewaysSettings;
use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\PaymentGateway;
use App\Models\SystemSetting;
use App\Models\TelegramUser;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Services\Family\FamilyBillingService;
use App\Services\Payment\Clients\MeldaPayApiClient;
use App\Services\Payment\MeldaPayAutoPollService;
use App\Services\Payment\QrisCheckoutService;
use App\Services\Telegram\Handlers\AdminNocHandler;
use App\Services\Telegram\Handlers\CustomerVoucherHandler;
use App\Services\Telegram\Handlers\FamilyMemberHandler;
use App\Services\Telegram\TelegramQrImageService;
use Carbon\Carbon;
use Database\Seeders\HotspotVoucherSeeder;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TrinetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MeldaPayGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE_QR_STRING = '00020101021226610014COM.GO-JEK.WWW01189360091431234567890210G1234567890303UMI51440014ID.CO.QRIS.WWW0215ID10234567890120303UMI520458125303360540450005802ID5912TRINET WIFI6007BANDUNG6105401116304ABCD';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolesAndPermissionsSeeder::class,
            MockInfrastructureSeeder::class,
            HotspotVoucherSeeder::class,
            TrinetSeeder::class,
        ]);

        // Keep retry & poll delays tiny inside tests while still exercising real loops
        config()->set('netcontrol.meldapay.rate_limit_retry_ms', 1);
        config()->set('netcontrol.meldapay.check_cache_seconds', 5);
        config()->set('netcontrol.meldapay.poll_delay_ms', 0);
    }

    protected function configureMeldaPayAsDefault(string $apiKey = 'LIVE_MELDAPAY_KEY_123', string $webhookSecret = 'whsec_meldapay_test_secret'): PaymentGateway
    {
        $client = app(MeldaPayApiClient::class);
        $gw = $client->saveSettings([
            'base_url' => 'https://meldapay.com',
            'api_key' => $apiKey,
            'webhook_secret' => $webhookSecret,
        ]);

        PaymentGateway::query()->whereKeyNot($gw->id)->update(['is_default' => false]);
        $gw->forceFill(['is_active' => true, 'is_default' => true, 'is_configured' => true])->save();

        // Configure Telegram Bot so notifications & delivery assertions can run against Http::fake()
        SystemSetting::setValue('telegram.bot_token', '123456:TEST_BOT_TOKEN', 'telegram', 'string', true);
        SystemSetting::setValue('telegram.admin_chat_ids', '999001', 'telegram', 'string', false);
        SystemSetting::setValue('telegram.bot_enabled', true, 'telegram', 'boolean', false);
        SystemSetting::setValue('telegram.admin_alerts_enabled', true, 'telegram', 'boolean', false);

        return $gw->fresh();
    }

    protected function superAdmin(): User
    {
        return User::query()->where('email', 'superadmin@netcontrol.local')->firstOrFail();
    }

    public function test_meldapay_client_create_qris_check_qris_and_rate_limit_auto_retry(): void
    {
        $this->configureMeldaPayAsDefault('SBX_TEST_KEY_999', 'secret_abc');

        $attempts = 0;
        Http::fake([
            'https://meldapay.com/api/v1/create/qris*' => function ($request) use (&$attempts) {
                $this->assertSame('SBX_TEST_KEY_999', $request->header('X-API-Key')[0] ?? null);
                $attempts++;

                // First call hits MeldaPay rate limit (HTTP 200 with success === false)
                if ($attempts === 1) {
                    return Http::response([
                        'success' => false,
                        'error' => 'Terlalu banyak request, coba lagi dalam 1 detik.',
                    ], 200);
                }

                return Http::response([
                    'success' => true,
                    'invoice_id' => 'INV-MELDA-001',
                    'amount' => 5000,
                    'fee' => 120,
                    'total' => 5120,
                    'net_amount' => 5000,
                    'qris_image' => 'https://meldapay.com/qr/INV-MELDA-001.png',
                    'qr_string' => self::SAMPLE_QR_STRING,
                    'payment_link' => 'https://meldapay.com/pay/INV-MELDA-001',
                    'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
                    'callback_url' => 'https://trinet.web.id/api/webhooks/meldapay',
                ], 200);
            },
            'https://meldapay.com/api/v1/check/qris*' => Http::response([
                'invoice_id' => 'INV-MELDA-001',
                'amount' => 5000,
                'fee' => 120,
                'total' => 5120,
                'net_amount' => 5000,
                'status' => 'paid',
                'completed_at' => now()->utc()->toIso8601String(),
            ], 200),
            'https://meldapay.com/api/v1/balance*' => Http::response([
                'username' => 'trinet_owner',
                'email' => 'owner@trinet.web.id',
                'balance' => 150000,
                'pending_balance' => 25000,
                'total_balance' => 175000,
            ], 200),
        ]);

        $client = app(MeldaPayApiClient::class);

        // Min/max validation before HTTP call
        $tooSmall = $client->createQris(500);
        $this->assertFalse($tooSmall['success']);
        $this->assertStringContainsString('Rp1.000', (string) $tooSmall['error']);

        // Auto-retry succeeds on attempt #2
        $created = $client->createQris(5000);
        $this->assertTrue($created['success']);
        $this->assertSame(2, $attempts);
        $this->assertSame('INV-MELDA-001', $created['invoice_id']);
        $this->assertSame(5120, $created['total']);
        $this->assertSame(5000, $created['net_amount']);
        $this->assertTrue($client->isSandboxKey());

        // Check QRIS status
        $checked = $client->checkQris('INV-MELDA-001');
        $this->assertTrue($checked['success']);
        $this->assertSame('paid', $checked['status']);
        $this->assertSame(120, $checked['fee']);

        // Check Balance
        $bal = $client->getBalance();
        $this->assertTrue($bal['success']);
        $this->assertSame('trinet_owner', $bal['username']);
        $this->assertSame(150000, $bal['balance']);
        $this->assertSame(175000, $bal['total_balance']);
    }

    public function test_buy_voucher_fee_display_for_buyer_paid_and_merchant_paid_scenarios(): void
    {
        $this->configureMeldaPayAsDefault();
        $profile = VoucherProfile::query()->where('is_public_qris', true)->orderBy('price_idr')->firstOrFail();
        $basePrice = (int) $profile->price_idr;

        Http::fake([
            'https://meldapay.com/api/v1/create/qris*' => Http::sequence()
                // Scenario 1: Fee borne by BUYER (total = amount + fee, net_amount = amount)
                ->push([
                    'success' => true,
                    'invoice_id' => 'INV-BUYER-FEE',
                    'amount' => $basePrice,
                    'fee' => 150,
                    'total' => $basePrice + 150,
                    'net_amount' => $basePrice,
                    'qris_image' => 'https://meldapay.com/qr/buyer.png',
                    'qr_string' => self::SAMPLE_QR_STRING,
                    'payment_link' => 'https://meldapay.com/pay/INV-BUYER-FEE',
                    'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
                ], 200)
                // Scenario 2: Fee borne by MERCHANT (total = amount, net_amount = amount - fee)
                ->push([
                    'success' => true,
                    'invoice_id' => 'INV-MERCHANT-FEE',
                    'amount' => $basePrice,
                    'fee' => 150,
                    'total' => $basePrice,
                    'net_amount' => $basePrice - 150,
                    'qris_image' => 'https://meldapay.com/qr/merchant.png',
                    'qr_string' => self::SAMPLE_QR_STRING,
                    'payment_link' => 'https://meldapay.com/pay/INV-MERCHANT-FEE',
                    'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
                ], 200),
        ]);

        Livewire::test(BuyVoucher::class)
            ->call('selectProfile', $profile->id)
            ->call('createOrder')
            ->assertSee('Biaya Admin QRIS')
            ->assertSee('Cek Status Pembayaran')
            ->assertDontSee('Buka Halaman Pembayaran MeldaPay')
            ->assertDontSee('https://meldapay.com/pay/INV-BUYER-FEE')
            ->assertDontSee('Konfirmasi Pembayaran via WhatsApp');

        $buyerOrder = VoucherOrder::query()->where('gateway_reference', 'INV-BUYER-FEE')->firstOrFail();
        $this->assertSame($basePrice + 150, (int) $buyerOrder->total_paid_idr);
        $this->assertSame($basePrice, (int) $buyerOrder->net_amount_idr);
        $this->assertSame(150, $buyerOrder->buyerFeeIdr());

        Livewire::test(BuyVoucher::class)
            ->call('selectProfile', $profile->id)
            ->call('createOrder')
            ->assertDontSee('Biaya Admin QRIS')
            ->assertDontSee('Buka Halaman Pembayaran MeldaPay')
            ->assertDontSee('https://meldapay.com/pay/INV-MERCHANT-FEE')
            ->assertDontSee('Konfirmasi Pembayaran via WhatsApp');

        $merchantOrder = VoucherOrder::query()->where('gateway_reference', 'INV-MERCHANT-FEE')->firstOrFail();
        $this->assertSame($basePrice, (int) $merchantOrder->total_paid_idr);
        $this->assertSame($basePrice - 150, (int) $merchantOrder->net_amount_idr);
        $this->assertSame(0, $merchantOrder->buyerFeeIdr());
    }

    public function test_meldapay_webhook_signature_security_and_withdraw_events(): void
    {
        $secret = 'whsec_strict_test_999';
        $this->configureMeldaPayAsDefault('LIVE_KEY', $secret);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $rawBody = json_encode([
            'event' => 'withdraw.success',
            'data' => [
                'invoice_id' => 'WD-1001',
                'amount' => 100000,
                'fee' => 2500,
                'status' => 'success',
            ],
            'timestamp' => now()->utc()->toIso8601String(),
        ]);

        // 1. Missing X-Signature -> HTTP 401
        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) $rawBody)->assertStatus(401);

        // 2. Wrong X-Signature -> HTTP 401
        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => 'deadbeef_invalid_signature',
        ], (string) $rawBody)->assertStatus(401);

        // 3. Valid HMAC-SHA256 raw body signature -> HTTP 200 + Admin Telegram alert
        $validSig = hash_hmac('sha256', (string) $rawBody, $secret);
        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $validSig,
        ], (string) $rawBody)->assertStatus(200)->assertJsonPath('ok', true);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org')
            && str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '999001'
            && str_contains((string) ($req['text'] ?? ''), 'Penarikan Saldo MeldaPay Berhasil'));
    }

    public function test_meldapay_deposit_paid_webhook_settles_voucher_order_delivers_telegram_and_is_idempotent(): void
    {
        $secret = 'whsec_voucher_idempotent';
        $this->configureMeldaPayAsDefault('LIVE_KEY', $secret);

        Http::fake([
            'https://meldapay.com/api/v1/create/qris*' => Http::response([
                'success' => true,
                'invoice_id' => 'INV-VOUCHER-777',
                'amount' => 5000,
                'fee' => 57,
                'total' => 5057,
                'net_amount' => 5000,
                'qris_image' => 'https://meldapay.com/qr/INV-VOUCHER-777.png',
                'qr_string' => self::SAMPLE_QR_STRING,
                'payment_link' => 'https://meldapay.com/pay/INV-VOUCHER-777',
                'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
            ], 200),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        $profile = VoucherProfile::query()->where('is_public_qris', true)->orderBy('price_idr')->firstOrFail();
        $buyer = TelegramUser::query()->create([
            'telegram_chat_id' => '777888',
            'full_name' => 'Pembeli MeldaPay',
            'role' => 'customer',
        ]);

        // Spy on TelegramQrImageService to guarantee exact EMVCo payload (000201..., >100 chars) is rendered
        $capturedPayloads = [];
        $realQr = new TelegramQrImageService;
        $this->app->instance(TelegramQrImageService::class, new class($realQr, $capturedPayloads) extends TelegramQrImageService
        {
            public array $captured = [];

            public function __construct(private TelegramQrImageService $inner, &$ref)
            {
                $this->captured = &$ref;
            }

            public function renderPng(string $qrisPayload, ?string $orderCode = null, ?int $amountIdr = null, string $title = 'TRINET QRIS', ?string $chatId = null): string
            {
                $this->captured[] = $qrisPayload;

                return $this->inner->renderPng($qrisPayload, $orderCode, $amountIdr, $title, $chatId);
            }
        });

        // Buyer initiates purchase via Telegram Bot -> sends real EMVCo QR PNG without payment_link or manual proof button
        app(CustomerVoucherHandler::class)->createAndSendVoucherOrder($buyer, $profile->id, 1);

        $this->assertCount(1, $capturedPayloads);
        $this->assertStringStartsWith('000201', $capturedPayloads[0]);
        $this->assertGreaterThan(100, strlen($capturedPayloads[0]));
        $this->assertSame(self::SAMPLE_QR_STRING, $capturedPayloads[0]);

        $order = VoucherOrder::query()->where('gateway_reference', 'INV-VOUCHER-777')->firstOrFail();
        $this->assertSame('meldapay', $order->gateway_provider);
        $this->assertSame('pending', $order->payment_status);

        // Verify Telegram photo sent WITHOUT "Link Pembayaran", WITHOUT payment_link URL, and WITHOUT "Kirim Bukti Pembayaran"
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendPhoto')
            && str_contains($req->body(), '777888')
            && str_contains($req->body(), 'Cek Status Pembayaran')
            && str_contains($req->body(), 'Batalkan Pesanan')
            && ! str_contains($req->body(), 'Link Pembayaran')
            && ! str_contains($req->body(), 'meldapay.com/pay')
            && ! str_contains($req->body(), 'Kirim Bukti Pembayaran'));

        // Fire MeldaPay deposit.paid webhook TWICE (idempotency test)
        $webhookBody = json_encode([
            'event' => 'deposit.paid',
            'data' => [
                'invoice_id' => 'INV-VOUCHER-777',
                'amount' => (int) $order->amount_idr,
                'fee' => 57,
                'total' => (int) $order->amount_idr + 57,
                'net_amount' => (int) $order->amount_idr,
                'status' => 'paid',
            ],
            'timestamp' => now()->utc()->toIso8601String(),
        ]);
        $sig = hash_hmac('sha256', (string) $webhookBody, $secret);

        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $sig,
        ], (string) $webhookBody)->assertStatus(200)->assertJsonPath('idempotent', false);

        $order->refresh()->load('items.voucher');
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('fulfilled', $order->fulfillment_status);
        $firstVoucherId = $order->items->first()?->voucher_id;
        $this->assertNotNull($firstVoucherId);
        $this->assertSame(1, VoucherSale::query()->where('voucher_order_id', $order->id)->count());

        // Second duplicate webhook call must be 100% idempotent
        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $sig,
        ], (string) $webhookBody)->assertStatus(200)->assertJsonPath('idempotent', true);

        $order->refresh()->load('items.voucher');
        $this->assertSame($firstVoucherId, $order->items->first()?->voucher_id);
        $this->assertSame(1, VoucherSale::query()->where('voucher_order_id', $order->id)->count());

        // Buyer received voucher delivery AND Admin received auto-settled notification with fee/net_amount
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '777888'
            && str_contains((string) ($req['text'] ?? ''), 'Voucher TRINET Aktif'));

        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '999001'
            && str_contains((string) ($req['text'] ?? ''), 'Lunas Otomatis (MeldaPay)')
            && str_contains((string) ($req['text'] ?? ''), 'Bersih Masuk (Net)'));
    }

    public function test_meldapay_deposit_paid_webhook_settles_family_invoice_restores_isolation_and_is_idempotent(): void
    {
        $secret = 'whsec_family_idempotent';
        $this->configureMeldaPayAsDefault('LIVE_KEY', $secret);

        $member = FamilyMember::query()->where('access_code', 'KEL-DEWI')->firstOrFail();
        $initialDue = Carbon::create(2027, 1, 15, 0, 0, 0, 'Asia/Jakarta');
        $member->forceFill([
            'status' => 'isolated',
            'billing_day' => 15,
            'next_due_date' => $initialDue->toDateString(),
            'monthly_price_idr' => 125000,
        ])->save();

        $tgMember = TelegramUser::query()->create([
            'telegram_chat_id' => '555444',
            'full_name' => 'Ibu Dewi',
            'role' => 'customer',
            'family_member_id' => $member->id,
            'notifications_enabled' => true,
        ]);

        Http::fake([
            'https://meldapay.com/api/v1/create/qris*' => Http::response([
                'success' => true,
                'invoice_id' => 'INV-FAM-888',
                'amount' => 125000,
                'fee' => 875,
                'total' => 125875,
                'net_amount' => 125000,
                'qris_image' => 'https://meldapay.com/qr/INV-FAM-888.png',
                'qr_string' => self::SAMPLE_QR_STRING,
                'payment_link' => 'https://meldapay.com/pay/INV-FAM-888',
                'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
            ], 200),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        // Initiate via MemberPortal Web -> no MeldaPay external payment_link rendered anywhere
        Livewire::test(MemberPortal::class)
            ->set('identifier', 'KEL-DEWI')
            ->call('signIn')
            ->call('payEarlyNow')
            ->assertSee('Biaya Admin QRIS')
            ->assertSee('Cek Status Pembayaran')
            ->assertDontSee('Buka Halaman Pembayaran MeldaPay')
            ->assertDontSee('meldapay.com/pay/INV-FAM-888')
            ->assertDontSee('Konfirmasi Pembayaran via WhatsApp');

        $invoice = FamilyInvoice::query()->where('gateway_reference', 'INV-FAM-888')->firstOrFail();
        $this->assertSame('meldapay', $invoice->payment_gateway);
        $this->assertSame(125875, (int) $invoice->total_paid_idr);

        $webhookBody = json_encode([
            'event' => 'deposit.paid',
            'data' => [
                'invoice_id' => 'INV-FAM-888',
                'amount' => 125000,
                'fee' => 875,
                'total' => 125875,
                'net_amount' => 125000,
                'status' => 'paid',
            ],
            'timestamp' => now()->utc()->toIso8601String(),
        ]);
        $sig = hash_hmac('sha256', (string) $webhookBody, $secret);

        // First webhook -> settles invoice, restores status=active, advances due date +1 month (to 2027-02-15)
        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $sig,
        ], (string) $webhookBody)->assertStatus(200)->assertJsonPath('idempotent', false);

        $invoice->refresh();
        $member->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('active', $member->status);
        $this->assertSame('2027-02-15', $member->next_due_date->toDateString());

        // Second duplicate webhook -> MUST NOT advance next_due_date a second time!
        $this->call('POST', '/api/webhooks/meldapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $sig,
        ], (string) $webhookBody)->assertStatus(200)->assertJsonPath('idempotent', true);

        $member->refresh();
        $this->assertSame('2027-02-15', $member->next_due_date->toDateString());

        // Member received Paid Receipt on Telegram & Admin received auto-settled notification
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '555444'
            && str_contains((string) ($req['text'] ?? ''), 'KWITANSI PEMBAYARAN LUNAS'));

        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '999001'
            && str_contains((string) ($req['text'] ?? ''), 'Tagihan Keluarga Lunas Otomatis (MeldaPay)'));
    }

    public function test_noc_payment_settings_and_telegram_admin_summary_show_meldapay_balance(): void
    {
        Http::fake([
            'https://meldapay.com/api/v1/balance*' => Http::response([
                'username' => 'trinet_noc',
                'email' => 'noc@trinet.web.id',
                'balance' => 250000,
                'pending_balance' => 15000,
                'total_balance' => 265000,
            ], 200),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200),
        ]);

        // Admin configures MeldaPay & tests live balance via NOC Settings UI
        Livewire::actingAs($this->superAdmin())
            ->test(PaymentGatewaysSettings::class)
            ->set('meldapayBaseUrl', 'https://meldapay.com')
            ->set('meldapayApiKey', 'LIVE_KEY_NOC_999')
            ->set('meldapayWebhookSecret', 'whsec_noc_999')
            ->call('saveMeldaPayConfig')
            ->set('activeGatewayProvider', 'meldapay')
            ->call('saveActiveGateway')
            ->call('testMeldaPayBalance')
            ->assertSee('trinet_noc')
            ->assertSee('Rp 250.000')
            ->assertSee('Rp 265.000')
            ->assertSee('/api/webhooks/meldapay');

        // Secrets are encrypted in system_settings
        $rawRow = SystemSetting::query()->where('key', 'payment.meldapay.api_key')->firstOrFail();
        $this->assertTrue($rawRow->is_secret);
        $this->assertNotSame('LIVE_KEY_NOC_999', $rawRow->value);
        $this->assertSame('LIVE_KEY_NOC_999', SystemSetting::getValue('payment.meldapay.api_key'));

        // Telegram Admin Summary displays Saldo MeldaPay (cached 60s)
        Cache::forget('meldapay:admin_balance');
        SystemSetting::setValue('telegram.bot_token', '123456:TEST_BOT_TOKEN', 'telegram', 'string', true);
        SystemSetting::setValue('telegram.admin_chat_ids', '999001', 'telegram', 'string', false);

        $adminTg = TelegramUser::query()->create([
            'telegram_chat_id' => '999001',
            'full_name' => 'Admin TRINET',
            'role' => 'admin',
        ]);

        app(AdminNocHandler::class)->handleCallback($adminTg, 'adm:summary');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '999001'
            && str_contains((string) ($req['text'] ?? ''), 'Saldo MeldaPay')
            && str_contains((string) ($req['text'] ?? ''), 'Rp 250.000'));
    }

    public function test_meldapay_scheduled_auto_poller_settles_pending_telegram_order_and_family_invoice_idempotently(): void
    {
        $this->configureMeldaPayAsDefault('LIVE_KEY', 'whsec_autopoller');

        $profile = VoucherProfile::query()->where('is_public_qris', true)->orderBy('price_idr')->firstOrFail();
        $buyer = TelegramUser::query()->create([
            'telegram_chat_id' => '333222111',
            'full_name' => 'Pembeli AutoPoll',
            'role' => 'customer',
        ]);

        $member = FamilyMember::query()->where('access_code', 'KEL-BUDI')->firstOrFail();
        $initialDue = Carbon::create(2027, 2, 10, 0, 0, 0, 'Asia/Jakarta');
        $member->forceFill([
            'status' => 'isolated',
            'billing_day' => 10,
            'next_due_date' => $initialDue->toDateString(),
            'monthly_price_idr' => 150000,
        ])->save();

        $tgFamily = TelegramUser::query()->create([
            'telegram_chat_id' => '444333222',
            'full_name' => 'Pak Budi',
            'role' => 'customer',
            'family_member_id' => $member->id,
            'notifications_enabled' => true,
        ]);

        Http::fake([
            'https://meldapay.com/api/v1/create/qris*' => Http::sequence()
                ->push([
                    'success' => true,
                    'invoice_id' => 'INV-POLL-VOUCHER',
                    'amount' => (int) $profile->price_idr,
                    'fee' => 50,
                    'total' => (int) $profile->price_idr + 50,
                    'net_amount' => (int) $profile->price_idr,
                    'qr_string' => self::SAMPLE_QR_STRING,
                    'payment_link' => 'https://meldapay.com/pay/INV-POLL-VOUCHER',
                    'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
                ], 200)
                ->push([
                    'success' => true,
                    'invoice_id' => 'INV-POLL-FAMILY',
                    'amount' => 150000,
                    'fee' => 900,
                    'total' => 150900,
                    'net_amount' => 150000,
                    'qr_string' => self::SAMPLE_QR_STRING,
                    'payment_link' => 'https://meldapay.com/pay/INV-POLL-FAMILY',
                    'expired_at' => now()->utc()->addMinutes(15)->toIso8601String(),
                ], 200),
            'https://meldapay.com/api/v1/check/qris?invoice_id=INV-POLL-VOUCHER' => Http::response([
                'invoice_id' => 'INV-POLL-VOUCHER',
                'amount' => (int) $profile->price_idr,
                'fee' => 50,
                'total' => (int) $profile->price_idr + 50,
                'net_amount' => (int) $profile->price_idr,
                'status' => 'paid',
                'completed_at' => now()->utc()->toIso8601String(),
            ], 200),
            'https://meldapay.com/api/v1/check/qris?invoice_id=INV-POLL-FAMILY' => Http::response([
                'invoice_id' => 'INV-POLL-FAMILY',
                'amount' => 150000,
                'fee' => 900,
                'total' => 150900,
                'net_amount' => 150000,
                'status' => 'paid',
                'completed_at' => now()->utc()->toIso8601String(),
            ], 200),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 50]], 200),
        ]);

        // Create pending Telegram voucher order AND pending Telegram family invoice
        app(CustomerVoucherHandler::class)->createAndSendVoucherOrder($buyer, $profile->id, 1);
        app(FamilyMemberHandler::class)->initiateFamilyPayment($tgFamily);

        // Ensure family Telegram QR photo also NEVER exposes MeldaPay payment_link
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendPhoto')
            && str_contains($req->body(), '444333222')
            && str_contains($req->body(), 'Cek Status Pembayaran')
            && ! str_contains($req->body(), 'Link Pembayaran')
            && ! str_contains($req->body(), 'meldapay.com/pay'));

        // Run scheduled auto-poller (simulating webhook missed/delayed)
        $firstRun = app(MeldaPayAutoPollService::class)->pollPending(0);
        $this->assertSame(1, $firstRun['settled_orders']);
        $this->assertSame(1, $firstRun['settled_invoices']);

        $order = VoucherOrder::query()->where('gateway_reference', 'INV-POLL-VOUCHER')->with('items.voucher')->firstOrFail();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('fulfilled', $order->fulfillment_status);
        $this->assertNotNull($order->items->first()?->voucher);

        $member->refresh();
        $this->assertSame('active', $member->status);
        $this->assertSame('2027-03-10', $member->next_due_date->toDateString());

        // Telegram buyer received voucher & family member received Paid Receipt automatically
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '333222111'
            && str_contains((string) ($req['text'] ?? ''), 'Voucher TRINET Aktif'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendMessage')
            && ($req['chat_id'] ?? null) === '444333222'
            && str_contains((string) ($req['text'] ?? ''), 'KWITANSI PEMBAYARAN LUNAS'));

        // Second run is 100% idempotent (0 pending remaining, due date unchanged)
        $secondRun = app(MeldaPayAutoPollService::class)->pollPending(0);
        $this->assertSame(0, $secondRun['checked_orders']);
        $this->assertSame(0, $secondRun['checked_invoices']);
        $this->assertSame('2027-03-10', $member->fresh()->next_due_date->toDateString());

        // Artisan command works cleanly
        $this->artisan('meldapay:poll-pending')->assertExitCode(0);
    }
}
