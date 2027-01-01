<?php

namespace App\Services\Telegram;

use App\Models\SystemSetting;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Centralized encrypted configuration & admin whitelist / pairing manager for TRINET Telegram Bot.
 * Stores secrets encrypted in system_settings with clean fallback to .env variables.
 */
class TelegramConfigService
{
    public function botToken(): string
    {
        $stored = (string) SystemSetting::getValue('telegram.bot_token', '');
        if ($stored !== '') {
            return $stored;
        }

        return trim((string) config('netcontrol.telegram.bot_token', ''));
    }

    public function hasBotToken(): bool
    {
        return $this->botToken() !== '';
    }

    public function webhookSecret(): string
    {
        $stored = (string) SystemSetting::getValue('telegram.webhook_secret', '');
        if ($stored !== '') {
            return $stored;
        }

        $envSecret = trim((string) config('netcontrol.telegram.webhook_secret', ''));
        if ($envSecret !== '') {
            return $envSecret;
        }

        return '';
    }

    public function ensureWebhookSecret(?int $updatedBy = null): string
    {
        $secret = $this->webhookSecret();
        if ($secret === '') {
            $secret = Str::random(40);
            SystemSetting::setValue('telegram.webhook_secret', $secret, 'telegram', 'string', true, 'Telegram Webhook Secret Token', $updatedBy);
        }

        return $secret;
    }

    public function botUsername(): string
    {
        return ltrim((string) SystemSetting::getValue('telegram.bot_username', ''), '@');
    }

    public function setBotUsername(string $username): void
    {
        SystemSetting::setValue('telegram.bot_username', ltrim(trim($username), '@'), 'telegram', 'string', false, 'Cached Telegram Bot Username');
    }

    /** @return array<int, string> */
    public function adminChatIds(): array
    {
        $raw = (string) SystemSetting::getValue('telegram.admin_chat_ids', '');
        if ($raw === '') {
            $raw = trim((string) config('netcontrol.telegram.admin_chat_ids', ''));
        }
        if ($raw === '') {
            $raw = trim((string) config('netcontrol.telegram.chat_id', ''));
        }

        $fromSettings = collect(preg_split('/[\s,;]+/', $raw) ?: [])
            ->map(fn ($id) => trim((string) $id))
            ->filter(fn ($id) => $id !== '')
            ->values();

        $fromUsers = TelegramUser::query()
            ->where('role', 'admin')
            ->pluck('telegram_chat_id')
            ->map(fn ($id) => trim((string) $id));

        return $fromSettings->merge($fromUsers)->unique()->values()->all();
    }

    public function isAdminChatId(string|int $chatId): bool
    {
        $target = trim((string) $chatId);
        if ($target === '') {
            return false;
        }

        return in_array($target, $this->adminChatIds(), true);
    }

    public function addAdminChatId(string|int $chatId, ?int $updatedBy = null): void
    {
        $target = trim((string) $chatId);
        if ($target === '') {
            return;
        }

        $existing = collect(preg_split('/[\s,;]+/', (string) SystemSetting::getValue('telegram.admin_chat_ids', '')) ?: [])
            ->map(fn ($id) => trim((string) $id))
            ->filter()
            ->push($target)
            ->unique()
            ->values()
            ->implode(',');

        SystemSetting::setValue('telegram.admin_chat_ids', $existing, 'telegram', 'string', false, 'Whitelisted Admin Telegram Chat IDs', $updatedBy);
    }

    public function isBotEnabled(): bool
    {
        return (bool) SystemSetting::getValue('telegram.bot_enabled', true);
    }

    public function isVoucherEnabled(): bool
    {
        return (bool) SystemSetting::getValue('telegram.voucher_enabled', true);
    }

    public function isMemberEnabled(): bool
    {
        return (bool) SystemSetting::getValue('telegram.member_enabled', true);
    }

    public function isAdminAlertsEnabled(): bool
    {
        return (bool) SystemSetting::getValue('telegram.admin_alerts_enabled', true);
    }

    public function isMemberRemindersEnabled(): bool
    {
        return (bool) SystemSetting::getValue('telegram.member_reminders_enabled', true);
    }

    public function webhookUrl(): string
    {
        $base = rtrim((string) config('app.url', 'https://trinet.web.id'), '/');

        return "{$base}/api/telegram/webhook";
    }

    public function webAppVoucherUrl(): string
    {
        $base = rtrim((string) config('app.url', 'https://trinet.web.id'), '/');

        return "{$base}/voucher";
    }

    /**
     * Save all Telegram Bot configuration from NOC Dashboard (preserving existing secrets if left blank).
     *
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(array $data, ?int $updatedBy = null): void
    {
        if (! empty($data['bot_token'])) {
            SystemSetting::setValue('telegram.bot_token', trim((string) $data['bot_token']), 'telegram', 'string', true, 'Encrypted Telegram Bot API Token', $updatedBy);
        }

        if (array_key_exists('webhook_secret', $data)) {
            $secret = trim((string) $data['webhook_secret']);
            if ($secret === '' && $this->webhookSecret() === '') {
                $secret = Str::random(40);
            }
            if ($secret !== '') {
                SystemSetting::setValue('telegram.webhook_secret', $secret, 'telegram', 'string', true, 'Telegram Webhook Secret Token', $updatedBy);
            }
        }

        if (array_key_exists('admin_chat_ids', $data)) {
            $cleaned = collect(preg_split('/[\s,;]+/', (string) $data['admin_chat_ids']) ?: [])
                ->map(fn ($id) => trim((string) $id))
                ->filter()
                ->unique()
                ->implode(',');
            SystemSetting::setValue('telegram.admin_chat_ids', $cleaned, 'telegram', 'string', false, 'Admin Telegram Chat IDs', $updatedBy);
        }

        foreach (['bot_enabled', 'voucher_enabled', 'member_enabled', 'admin_alerts_enabled', 'member_reminders_enabled'] as $flag) {
            if (array_key_exists($flag, $data)) {
                SystemSetting::setValue("telegram.{$flag}", (bool) $data[$flag], 'telegram', 'boolean', false, "Telegram {$flag}", $updatedBy);
            }
        }
    }

    /**
     * Generate a one-time 8-char Admin Pairing Code (valid 10 minutes).
     */
    public function generateAdminPairingCode(int $createdByUserId): string
    {
        $code = 'TRN-'.strtoupper(Str::random(6));
        Cache::put("telegram:admin_pair:{$code}", [
            'user_id' => $createdByUserId,
            'created_at' => now()->toIso8601String(),
        ], now()->addMinutes(10));

        return $code;
    }

    /**
     * Consume a one-time Admin Pairing Code. Returns true if valid.
     */
    public function consumeAdminPairingCode(string $code): bool
    {
        $normalized = strtoupper(trim($code));
        $key = "telegram:admin_pair:{$normalized}";
        if (! Cache::has($key)) {
            return false;
        }
        Cache::forget($key);

        return true;
    }
}
