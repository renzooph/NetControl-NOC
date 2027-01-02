<?php

namespace Tests\Feature;

use App\Livewire\Settings\TelegramBotManager;
use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\PaymentGateway;
use App\Models\TelegramUser;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Services\Payment\Adapters\ManualQrisGatewayAdapter;
use App\Services\Telegram\TelegramConfigService;
use App\Services\Telegram\TelegramQrImageService;
use Database\Seeders\HotspotVoucherSeeder;
use Database\Seeders\MockInfrastructureSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TrinetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    protected string $webhookSecret = 'super-secret-telegram-webhook-token-2027';

    protected string $adminChatId = '999000111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolesAndPermissionsSeeder::class,
            MockInfrastructureSeeder::class,
            HotspotVoucherSeeder::class,
            TrinetSeeder::class,
        ]);

        $cfg = app(TelegramConfigService::class);
        $cfg->saveSettings([
            'bot_token' => '123456:TEST-BOT-TOKEN',
            'webhook_secret' => $this->webhookSecret,
            'admin_chat_ids' => $this->adminChatId,
            'bot_enabled' => true,
            'voucher_enabled' => true,
            'member_enabled' => true,
            'admin_alerts_enabled' => true,
            'member_reminders_enabled' => true,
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

    public function test_webhook_rejects_invalid_secret_with_403_and_accepts_valid_secret_with_200(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $update = [
            'update_id' => 1001,
            'message' => [
                'message_id' => 10,
                'from' => ['id' => 555111, 'first_name' => 'Budi', 'username' => 'budi_user'],
                'chat' => ['id' => 555111, 'type' => 'private'],
                'text' => '/start',
            ],
        ];

        // Missing header -> 403
        $this->postJson('/api/telegram/webhook', $update)->assertStatus(403);

        // Wrong secret -> 403
        $this->postJson('/api/telegram/webhook', $update, [
            'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
        ])->assertStatus(403);

        // Valid secret -> 200 + user created & menu sent
        $this->postJson('/api/telegram/webhook', $update, [
            'X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret,
        ])->assertStatus(200)->assertJson(['ok' => true]);

        $this->assertDatabaseHas('telegram_users', [
            'telegram_chat_id' => '555111',
            'telegram_username' => 'budi_user',
            'role' => 'customer',
        ]);
    }

    public function test_dynamic_qris_png_render_voucher_purchase_proof_upload_and_admin_1tap_approval(): void
    {
        // Configure manual_qris as default active gateway with static EMV QRIS payload
        $staticQris = '00020101021126570011ID.DANA.WWW011893600915300000000102150000000000000010303UMI51440014ID.CO.QRIS.WWW0215ID10200000000010303UMI5204549953033605802ID5910TRINET_NET6007JAKARTA6105123456304AAAA';
        $dynamicQris = ManualQrisGatewayAdapter::buildDynamicQris($staticQris, 5000);
        $this->assertStringContainsString('010212', $dynamicQris);
        $this->assertStringContainsString('54045000', $dynamicQris);

        // Verify server-side QR matrix & PNG rendering encode the real EMVCo payload (NOT empty Version 1 21x21!)
        $qrService = app(TelegramQrImageService::class);
        $matrix = $qrService->buildMatrix($dynamicQris);
        $this->assertGreaterThan(1, $matrix->getVersion()->getVersionNumber(), 'QRIS matrix must not be Version 1');
        $this->assertGreaterThan(45, $matrix->getSize(), 'QRIS matrix must be much larger than 21x21');

        $png = $qrService->renderPng($dynamicQris, 'ORD-TEST-01', 5000);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $this->assertGreaterThan(1000, strlen($png));
        // Inspect PNG IHDR dimensions (bytes 16..23) -> must be >= 640px wide for Telegram compression safety
        $dims = unpack('Nwidth/Nheight', substr($png, 16, 8));
        $this->assertGreaterThanOrEqual(640, $dims['width']);
        $this->assertGreaterThanOrEqual(640, $dims['height']);

        // Reject invalid / short / order-code payloads & log error to telegram_logs
        try {
            $qrService->renderPng('ORD-SHORT-INVALID', 'ORD-SHORT-INVALID', 5000, 'TRINET QRIS', '99999');
            $this->fail('Expected InvalidArgumentException for non-EMVCo payload.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('000201', $e->getMessage());
        }
        $this->assertDatabaseHas('telegram_logs', [
            'event_type' => 'qris_invalid_payload',
            'command_or_action' => 'ORD-SHORT-INVALID',
            'status' => 'failed',
        ]);

        PaymentGateway::query()->update(['is_default' => false]);
        $manual = PaymentGateway::query()->where('provider', 'manual_qris')->firstOrFail();
        $manual->forceFill(['is_active' => true, 'is_default' => true, 'is_configured' => true]);
        $manual->setCredentials(['static_qris_payload' => $staticQris]);
        $manual->save();

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        $profile = VoucherProfile::query()->where('code', 'VC-1D')->firstOrFail();
        $buyerChat = '777888999';

        // 1. Buyer clicks quantity 1x -> creates VoucherOrder + sends QRIS PNG via sendPhoto
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 2001,
            'callback_query' => [
                'id' => 'cb-1',
                'from' => ['id' => (int) $buyerChat, 'first_name' => 'Andi'],
                'message' => ['message_id' => 50, 'chat' => ['id' => (int) $buyerChat]],
                'data' => "cust:qty:{$profile->id}:1",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $order = VoucherOrder::query()->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('pending', $order->payment_status);
        $this->assertStringContainsString('54045000', (string) $order->qris_payload);

        // 2. Buyer clicks "Kirim Bukti Pembayaran" then uploads photo
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 2002,
            'callback_query' => [
                'id' => 'cb-2',
                'from' => ['id' => (int) $buyerChat, 'first_name' => 'Andi'],
                'message' => ['message_id' => 51, 'chat' => ['id' => (int) $buyerChat]],
                'data' => "cust:ord_proof:{$order->id}",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 2003,
            'message' => [
                'message_id' => 52,
                'from' => ['id' => (int) $buyerChat, 'first_name' => 'Andi'],
                'chat' => ['id' => (int) $buyerChat, 'type' => 'private'],
                'photo' => [['file_id' => 'AgACAgUAAxk_PROOF_PHOTO']],
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        // 3. Admin clicks 1-tap "Konfirmasi Lunas & Kirim Voucher"
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 2004,
            'callback_query' => [
                'id' => 'cb-3',
                'from' => ['id' => (int) $this->adminChatId, 'first_name' => 'Admin NOC'],
                'message' => ['message_id' => 60, 'chat' => ['id' => (int) $this->adminChatId]],
                'data' => "adm:ord_approve:{$order->id}",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $order->refresh()->load('items.voucher');
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('fulfilled', $order->fulfillment_status);
        $this->assertNotNull($order->items->first()?->voucher);

        // Verify Telegram sendPhoto (QRIS) & voucher delivery message were sent to buyer
        Http::assertSent(fn ($req) => str_contains($req->url(), '/sendPhoto'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/sendMessage')
            && (string) ($req['chat_id'] ?? '') === $buyerChat
            && str_contains((string) ($req['text'] ?? ''), 'Voucher TRINET Aktif'));
    }

    public function test_non_admin_blocked_from_admin_command_and_admin_pairing_works(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $normalChat = '111222333';

        // Non-admin attempts /admin -> politely denied
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 3001,
            'message' => [
                'message_id' => 70,
                'from' => ['id' => (int) $normalChat, 'first_name' => 'Guest'],
                'chat' => ['id' => (int) $normalChat, 'type' => 'private'],
                'text' => '/admin',
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/sendMessage')
            && (string) ($req['chat_id'] ?? '') === $normalChat
            && str_contains((string) ($req['text'] ?? ''), 'Akses Ditolak'));

        // Generate one-time pairing code from NOC Admin & pair via /pair CODE
        $code = app(TelegramConfigService::class)->generateAdminPairingCode($this->superAdmin()->id);

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 3002,
            'message' => [
                'message_id' => 71,
                'from' => ['id' => (int) $normalChat, 'first_name' => 'New Admin'],
                'chat' => ['id' => (int) $normalChat, 'type' => 'private'],
                'text' => "/pair {$code}",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $this->assertTrue(app(TelegramConfigService::class)->isAdminChatId($normalChat));
        $this->assertDatabaseHas('telegram_users', [
            'telegram_chat_id' => $normalChat,
            'role' => 'admin',
        ]);
    }

    public function test_family_member_auto_links_via_hmac_deeplink_and_pays_early_and_web_direct_link_works(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $member = FamilyMember::query()->where('access_code', 'KEL-BUDI')->firstOrFail();
        $member->forceFill(['connection_mode' => 'pppoe'])->save();
        $token = $member->directAccessToken();
        $memberChat = '444555666';

        // Direct web portal HMAC route /m/{code}/{token} works
        $this->get("/m/{$member->access_code}/{$token}")
            ->assertOk()
            ->assertSee('Keluarga Pak Budi');

        // Invalid Telegram deep-link token does NOT link
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 4001,
            'message' => [
                'message_id' => 80,
                'from' => ['id' => (int) $memberChat, 'first_name' => 'Pak Budi'],
                'chat' => ['id' => (int) $memberChat, 'type' => 'private'],
                'text' => "/start m_{$member->access_code}_BADTOKEN123",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $this->assertNull(TelegramUser::query()->where('telegram_chat_id', $memberChat)->value('family_member_id'));

        // Valid HMAC deep-link auto-links account & shows PPPoE live status
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 4002,
            'message' => [
                'message_id' => 81,
                'from' => ['id' => (int) $memberChat, 'first_name' => 'Pak Budi'],
                'chat' => ['id' => (int) $memberChat, 'type' => 'private'],
                'text' => "/start m_{$member->access_code}_{$token}",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $this->assertSame($member->id, TelegramUser::query()->where('telegram_chat_id', $memberChat)->value('family_member_id'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/sendMessage')
            && (string) ($req['chat_id'] ?? '') === $memberChat
            && str_contains((string) ($req['text'] ?? ''), 'PPPoE Online'));

        // Member clicks Bayar Tagihan Sekarang (early pay) -> creates invoice & Admin approves
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 4003,
            'callback_query' => [
                'id' => 'cb-fam-pay',
                'from' => ['id' => (int) $memberChat, 'first_name' => 'Pak Budi'],
                'message' => ['message_id' => 82, 'chat' => ['id' => (int) $memberChat]],
                'data' => 'fam:pay_now',
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $invoice = FamilyInvoice::query()->where('family_member_id', $member->id)->latest('id')->first();
        $this->assertNotNull($invoice);

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 4004,
            'callback_query' => [
                'id' => 'cb-adm-inv',
                'from' => ['id' => (int) $this->adminChatId, 'first_name' => 'Admin'],
                'message' => ['message_id' => 83, 'chat' => ['id' => (int) $this->adminChatId]],
                'data' => "adm:inv_approve:{$invoice->id}:qris",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $this->webhookSecret])->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/sendMessage')
            && (string) ($req['chat_id'] ?? '') === $memberChat
            && str_contains((string) ($req['text'] ?? ''), 'KWITANSI PEMBAYARAN LUNAS'));
    }

    public function test_noc_telegram_bot_settings_page_rbac_and_artisan_setup_command(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'trinet_noc_bot', 'url' => 'https://trinet.web.id/api/telegram/webhook']], 200),
        ]);

        // Cashier forbidden from /telegram-bot
        $this->actingAs($this->cashier())->get('/telegram-bot')->assertForbidden();

        // Super Admin accesses /telegram-bot & generates pairing code
        $this->actingAs($this->superAdmin())->get('/telegram-bot')->assertOk()->assertSee('TRINET Telegram Bot Center');

        Livewire::actingAs($this->superAdmin())
            ->test(TelegramBotManager::class)
            ->call('generatePairingCode')
            ->assertNotSet('generatedPairingCode', null)
            ->call('setupWebhook');

        $this->artisan('telegram:setup-webhook')->assertExitCode(0);
        $this->artisan('telegram:webhook-info')->assertExitCode(0);
    }
}
