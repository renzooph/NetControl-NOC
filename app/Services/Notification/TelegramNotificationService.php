<?php

namespace App\Services\Notification;

use App\Models\Alert;
use App\Models\NotificationChannel;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Http;
use Throwable;

class TelegramNotificationService
{
    public function sendAlert(Alert $alert, bool $isRecovery = false): ?NotificationLog
    {
        $channel = NotificationChannel::query()
            ->where('type', 'telegram')
            ->where('is_enabled', true)
            ->first();

        if (! $channel) {
            return null;
        }

        if (! $isRecovery && ! $this->meetsSeverity($alert->severity, $channel->min_severity)) {
            return null;
        }

        if ($isRecovery && ! $channel->notify_on_recovery) {
            return null;
        }

        $prefix = $isRecovery ? '[RECOVERED]' : '['.strtoupper($alert->severity).']';
        $simTag = $alert->is_simulated ? " [SIMULATION]" : '';
        $timeWib = ($isRecovery ? now() : $alert->triggered_at)
            ->copy()
            ->timezone(config('netcontrol.display_timezone', 'Asia/Jakarta'))
            ->format('d M Y H:i:s').' WIB';

        $text = "{$prefix}{$simTag} NetControl NOC\n"
            ."Event: {$alert->title}\n"
            ."Details: {$alert->message}\n"
            ."Time: {$timeWib}";

        return $this->dispatch($channel, $text, $isRecovery ? 'recovery' : $alert->event_type, $alert);
    }

    public function sendTestNotification(NotificationChannel $channel): NotificationLog
    {
        $timeWib = now()->timezone(config('netcontrol.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i:s').' WIB';
        $text = "[TEST] NetControl NOC Telegram Integration\n"
            ."Status: Connection test triggered from NOC Dashboard.\n"
            ."Active Driver: ".strtoupper((string) config('netcontrol.driver', 'mock'))."\n"
            ."Time: {$timeWib}";

        $log = $this->dispatch($channel, $text, 'test_notification', null);

        $channel->forceFill([
            'last_tested_at' => now()->utc(),
            'last_test_status' => $log->status,
        ])->save();

        return $log;
    }

    public function dispatch(NotificationChannel $channel, string $message, string $eventType, ?Alert $alert = null): NotificationLog
    {
        $config = $channel->getConfig();
        $tgCfg = app(\App\Services\Telegram\TelegramConfigService::class);
        $botToken = ($config['bot_token'] ?? '') ?: $tgCfg->botToken();
        $chatId = ($config['chat_id'] ?? '') ?: ($tgCfg->adminChatIds()[0] ?? config('netcontrol.telegram.chat_id'));

        if (! $botToken || ! $chatId) {
            return NotificationLog::query()->create([
                'notification_channel_id' => $channel->id,
                'alert_id' => $alert?->id,
                'event_type' => $eventType,
                'recipient' => (string) ($chatId ?: 'unconfigured'),
                'payload' => $message,
                'status' => 'failed',
                'error_message' => 'Telegram bot_token or chat_id is not configured.',
                'sent_at' => now()->utc(),
            ]);
        }

        $baseUrl = rtrim((string) config('netcontrol.telegram.api_base_url', 'https://api.telegram.org'), '/');

        try {
            $response = Http::timeout(10)->post("{$baseUrl}/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
                'disable_web_page_preview' => true,
            ]);

            return NotificationLog::query()->create([
                'notification_channel_id' => $channel->id,
                'alert_id' => $alert?->id,
                'event_type' => $eventType,
                'recipient' => (string) $chatId,
                'payload' => $message,
                'status' => $response->successful() ? 'sent' : 'failed',
                'response_body' => $response->body(),
                'error_message' => $response->successful() ? null : 'Telegram API returned HTTP '.$response->status(),
                'sent_at' => now()->utc(),
            ]);
        } catch (Throwable $e) {
            return NotificationLog::query()->create([
                'notification_channel_id' => $channel->id,
                'alert_id' => $alert?->id,
                'event_type' => $eventType,
                'recipient' => (string) $chatId,
                'payload' => $message,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'sent_at' => now()->utc(),
            ]);
        }
    }

    protected function meetsSeverity(string $actual, string $minimum): bool
    {
        $rank = ['info' => 1, 'warning' => 2, 'critical' => 3];

        return ($rank[$actual] ?? 1) >= ($rank[$minimum] ?? 2);
    }
}
