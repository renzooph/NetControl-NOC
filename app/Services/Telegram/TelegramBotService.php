<?php

namespace App\Services\Telegram;

use App\Models\TelegramLog;
use App\Models\TelegramUser;
use App\Services\Telegram\Handlers\AdminNocHandler;
use App\Services\Telegram\Handlers\CustomerVoucherHandler;
use App\Services\Telegram\Handlers\FamilyMemberHandler;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Main Telegram Bot Update Dispatcher.
 * Upserts TelegramUser, enforces per-chat rate limits, logs inbound events, and routes to modular handlers.
 */
class TelegramBotService
{
    public function __construct(
        protected TelegramApiClient $api,
        protected TelegramConfigService $config,
        protected CustomerVoucherHandler $customerHandler,
        protected FamilyMemberHandler $familyHandler,
        protected AdminNocHandler $adminHandler,
    ) {}

    /** @param array<string, mixed> $update */
    public function handleUpdate(array $update): void
    {
        if (! $this->config->isBotEnabled()) {
            return;
        }

        if (isset($update['callback_query'])) {
            $this->handleCallbackQuery($update['callback_query']);

            return;
        }

        if (isset($update['message'])) {
            $this->handleMessage($update['message']);
        }
    }

    /** @param array<string, mixed> $cb */
    protected function handleCallbackQuery(array $cb): void
    {
        $cbId = (string) ($cb['id'] ?? '');
        $from = $cb['from'] ?? [];
        $msg = $cb['message'] ?? [];
        $chatId = (string) ($msg['chat']['id'] ?? $from['id'] ?? '');
        $messageId = isset($msg['message_id']) ? (int) $msg['message_id'] : null;
        $data = trim((string) ($cb['data'] ?? ''));

        if ($cbId !== '') {
            // Answer immediately so Telegram client never shows a loading spinner or times out
            $this->api->answerCallbackQuery($cbId);
        }

        if ($chatId === '' || $data === '' || strlen($data) > 128) {
            return;
        }

        if ($this->isRateLimited($chatId)) {
            return;
        }

        $user = $this->upsertUser($chatId, $from);
        $this->logInbound($chatId, 'callback_query', $data, ['message_id' => $messageId]);

        try {
            if (str_starts_with($data, 'adm:')) {
                $this->adminHandler->handleCallback($user, $data, $messageId);
            } elseif (str_starts_with($data, 'fam:')) {
                $this->familyHandler->handleCallback($user, $data, $messageId);
            } else {
                $this->customerHandler->handleCallback($user, $data, $messageId);
            }
        } catch (Throwable $e) {
            $this->logInbound($chatId, 'callback_error', $data, ['error' => $e->getMessage()], 'failed', $e->getMessage());
            $this->api->sendMessage($chatId, '⚠️ Terjadi gangguan saat memproses permintaan. Silakan coba kembali.');
        }
    }

    /** @param array<string, mixed> $message */
    protected function handleMessage(array $message): void
    {
        $chatId = (string) ($message['chat']['id'] ?? '');
        $from = $message['from'] ?? [];
        if ($chatId === '') {
            return;
        }

        if ($this->isRateLimited($chatId)) {
            $this->api->sendMessage($chatId, '⏳ Mohon tunggu beberapa detik sebelum mengirim pesan berikutnya.');

            return;
        }

        $user = $this->upsertUser($chatId, $from);
        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
        $photoFileId = ! empty($message['photo']) && is_array($message['photo'])
            ? (string) (end($message['photo'])['file_id'] ?? '')
            : null;
        $documentFileId = ! empty($message['document']['file_id'])
            ? (string) $message['document']['file_id']
            : null;

        $this->logInbound($chatId, $photoFileId ? 'photo' : ($documentFileId ? 'document' : 'message'), $text !== '' ? substr($text, 0, 80) : '(media)', [
            'has_photo' => (bool) $photoFileId,
            'has_document' => (bool) $documentFileId,
            'state' => $user->state,
        ]);

        try {
            // 1. Media Proof Upload States (Manual QRIS Voucher OR Family Billing)
            if (($photoFileId || $documentFileId) && $user->state === 'awaiting_voucher_proof') {
                $this->customerHandler->handleProofUpload($user, $photoFileId, $documentFileId);

                return;
            }
            if (($photoFileId || $documentFileId) && $user->state === 'awaiting_family_proof') {
                $this->familyHandler->handleProofUpload($user, $photoFileId, $documentFileId);

                return;
            }

            // 2. Slash Commands
            if (str_starts_with($text, '/')) {
                $parts = preg_split('/\s+/', $text, 2) ?: [$text];
                $cmd = strtolower(explode('@', $parts[0])[0]);
                $arg = trim((string) ($parts[1] ?? ''));

                if ($cmd === '/start') {
                    if ($arg !== '' && str_starts_with($arg, 'm_')) {
                        if ($this->familyHandler->handleDeepLink($user, $arg)) {
                            return;
                        }
                    }
                    $this->customerHandler->showMainMenu($user);

                    return;
                }

                if ($cmd === '/menu') {
                    $this->customerHandler->showMainMenu($user);

                    return;
                }

                if ($cmd === '/beli') {
                    $this->customerHandler->showCategoryMenu($user);

                    return;
                }

                if ($cmd === '/cek') {
                    $this->customerHandler->startOrderLookup($user);

                    return;
                }

                if ($cmd === '/member') {
                    $this->familyHandler->handleCallback($user, 'fam:portal');

                    return;
                }

                if ($cmd === '/admin') {
                    $this->adminHandler->showAdminMenu($user);

                    return;
                }

                if ($cmd === '/pair') {
                    if ($arg === '') {
                        $this->api->sendMessage($chatId, 'ℹ️ Gunakan format: <code>/pair KODE-PAIRING</code> (dapatkan kode dari halaman Telegram Bot di NOC Web).');

                        return;
                    }
                    $this->adminHandler->handlePairingCommand($user, $arg);

                    return;
                }
            }

            // 3. Multi-Step Stateful Text Flows
            if (in_array($user->state, ['awaiting_lookup_order_code', 'awaiting_lookup_pin'], true)) {
                $this->customerHandler->handleLookupText($user, $text);

                return;
            }

            if (in_array($user->state, ['awaiting_family_identifier', 'awaiting_family_pin'], true)) {
                $this->familyHandler->handleLinkText($user, $text);

                return;
            }

            if (in_array($user->state, ['admin_searching_member', 'admin_awaiting_broadcast'], true)) {
                $this->adminHandler->handleAdminText($user, $text);

                return;
            }

            // Fallback: show clean Main Menu
            $this->customerHandler->showMainMenu($user);
        } catch (Throwable $e) {
            $this->logInbound($chatId, 'message_error', substr($text, 0, 80), ['error' => $e->getMessage()], 'failed', $e->getMessage());
            $this->api->sendMessage($chatId, '⚠️ Terjadi kendala teknis sementara. Ketik /menu untuk kembali.');
        }
    }

    /**
     * Setup Telegram webhook, bot command list, and Mini App Menu Button.
     *
     * @return array<string, mixed>
     */
    public function setupWebhookAndCommands(): array
    {
        $secret = $this->config->ensureWebhookSecret();
        $url = $this->config->webhookUrl();

        $me = $this->api->getMe();
        $webhook = $this->api->setWebhook($url, $secret);
        $commands = $this->api->setMyCommands([
            ['command' => 'start', 'description' => 'Mulai & buka menu utama TRINET'],
            ['command' => 'menu', 'description' => 'Tampilkan menu layanan TRINET'],
            ['command' => 'beli', 'description' => 'Beli voucher WiFi via QRIS'],
            ['command' => 'cek', 'description' => 'Cek pesanan & ambil ulang voucher'],
            ['command' => 'member', 'description' => 'Portal Member Keluarga & tagihan'],
            ['command' => 'admin', 'description' => 'Dashboard Admin NOC (khusus Admin)'],
        ]);
        $menuBtn = $this->api->setChatMenuButtonWebApp('Beli Voucher', $this->config->webAppVoucherUrl());

        return [
            'ok' => ! empty($webhook['ok']),
            'webhook_url' => $url,
            'me' => $me,
            'webhook' => $webhook,
            'commands' => $commands,
            'menu_button' => $menuBtn,
        ];
    }

    /** @param array<string, mixed> $from */
    protected function upsertUser(string $chatId, array $from): TelegramUser
    {
        $fullName = trim(((string) ($from['first_name'] ?? '')).' '.((string) ($from['last_name'] ?? '')));
        $username = isset($from['username']) ? (string) $from['username'] : null;

        $user = TelegramUser::query()->firstOrCreate(
            ['telegram_chat_id' => $chatId],
            [
                'telegram_username' => $username,
                'full_name' => $fullName ?: null,
                'role' => $this->config->isAdminChatId($chatId) ? 'admin' : 'customer',
                'notifications_enabled' => true,
                'last_interaction_at' => now()->utc(),
            ]
        );

        $updates = ['last_interaction_at' => now()->utc()];
        if ($fullName !== '' && $user->full_name !== $fullName) {
            $updates['full_name'] = $fullName;
        }
        if ($username !== null && $user->telegram_username !== $username) {
            $updates['telegram_username'] = $username;
        }
        if ($this->config->isAdminChatId($chatId) && $user->role !== 'admin') {
            $updates['role'] = 'admin';
        }
        $user->forceFill($updates)->save();

        return $user;
    }

    protected function isRateLimited(string $chatId): bool
    {
        $key = "tg-bot-rate:{$chatId}";
        if (RateLimiter::tooManyAttempts($key, 25)) {
            return true;
        }
        RateLimiter::hit($key, 60);

        return false;
    }

    protected function logInbound(string $chatId, string $eventType, string $action, array $summary = [], string $status = 'ok', ?string $error = null): void
    {
        try {
            TelegramLog::query()->create([
                'direction' => 'inbound',
                'telegram_chat_id' => $chatId,
                'event_type' => $eventType,
                'command_or_action' => substr($action, 0, 120),
                'payload_summary' => $summary,
                'status' => $status,
                'error_message' => $error,
                'created_at' => now()->utc(),
            ]);
        } catch (Throwable) {
            // Safe ignore
        }
    }
}
