<?php

namespace App\Services\Notification;

use App\Models\CustomerNotification;
use App\Models\NotificationChannel;
use App\Models\NotificationTemplate;
use Illuminate\Support\Facades\Http;
use Throwable;

class NotificationCenterService
{
    public function __construct(
        protected TelegramNotificationService $telegram,
    ) {}

    /**
     * Dispatch a notification using an editable template.
     *
     * @param  array<string, scalar|null>  $variables
     */
    public function notify(string $eventKey, array $variables = [], ?string $whatsappRecipient = null): void
    {
        $template = NotificationTemplate::query()
            ->where('event_key', $eventKey)
            ->where('is_enabled', true)
            ->first();

        $body = $template
            ? $this->renderTemplate($template->body_template, $variables)
            : $this->fallbackBody($eventKey, $variables);

        $channel = $template?->channel ?? 'telegram';

        if (in_array($channel, ['telegram', 'both'], true)) {
            $this->sendTelegram($eventKey, $body);
        }

        if (in_array($channel, ['whatsapp', 'both'], true) && $whatsappRecipient) {
            $this->sendWhatsApp($eventKey, $whatsappRecipient, $body);
        }
    }

    public function sendTelegram(string $eventKey, string $body): CustomerNotification
    {
        $channel = NotificationChannel::query()
            ->where('type', 'telegram')
            ->where('is_enabled', true)
            ->first();

        if (! $channel) {
            $botToken = (string) config('netcontrol.telegram.bot_token');
            $chatId = (string) config('netcontrol.telegram.chat_id');

            if ($botToken === '' || $chatId === '') {
                return CustomerNotification::query()->create([
                    'channel' => 'telegram',
                    'recipient' => 'admin-telegram',
                    'event_key' => $eventKey,
                    'body' => $body,
                    'status' => 'unconfigured',
                    'error_message' => 'Telegram bot token or chat ID not configured.',
                ]);
            }

            $channel = NotificationChannel::query()->firstOrCreate(
                ['type' => 'telegram', 'name' => 'Telegram NOC'],
                ['is_enabled' => true, 'min_severity' => 'info', 'notify_on_recovery' => true]
            );
        }

        $log = $this->telegram->dispatch($channel, $body, $eventKey, null);

        return CustomerNotification::query()->create([
            'channel' => 'telegram',
            'recipient' => $log->recipient,
            'event_key' => $eventKey,
            'body' => $body,
            'status' => $log->status === 'sent' ? 'sent' : ($log->error_message && str_contains($log->error_message, 'not configured') ? 'unconfigured' : 'failed'),
            'error_message' => $log->error_message,
            'sent_at' => $log->status === 'sent' ? now()->utc() : null,
        ]);
    }

    public function sendWhatsApp(string $eventKey, string $recipient, string $body): CustomerNotification
    {
        $normalized = $this->normalizeIndonesianPhone($recipient);
        $enabled = (bool) config('netcontrol.whatsapp.enabled', false);
        $apiUrl = trim((string) config('netcontrol.whatsapp.api_url', ''));
        $apiToken = trim((string) config('netcontrol.whatsapp.api_token', ''));

        if (! $enabled || $apiUrl === '' || $apiToken === '') {
            return CustomerNotification::query()->create([
                'channel' => 'whatsapp',
                'recipient' => $normalized,
                'event_key' => $eventKey,
                'body' => $body,
                'status' => 'unconfigured',
                'error_message' => 'WhatsApp official API credentials (WHATSAPP_API_URL / WHATSAPP_API_TOKEN) are not configured.',
            ]);
        }

        try {
            $provider = (string) config('netcontrol.whatsapp.provider', 'meta_cloud');
            $payload = $provider === 'meta_cloud'
                ? [
                    'messaging_product' => 'whatsapp',
                    'to' => $normalized,
                    'type' => 'text',
                    'text' => ['body' => $body],
                ]
                : [
                    'to' => $normalized,
                    'message' => $body,
                ];

            $response = Http::withToken($apiToken)
                ->timeout(10)
                ->acceptJson()
                ->post($apiUrl, $payload);

            return CustomerNotification::query()->create([
                'channel' => 'whatsapp',
                'recipient' => $normalized,
                'event_key' => $eventKey,
                'body' => $body,
                'status' => $response->successful() ? 'sent' : 'failed',
                'error_message' => $response->successful() ? null : 'WhatsApp API HTTP '.$response->status(),
                'sent_at' => $response->successful() ? now()->utc() : null,
            ]);
        } catch (Throwable $e) {
            return CustomerNotification::query()->create([
                'channel' => 'whatsapp',
                'recipient' => $normalized,
                'event_key' => $eventKey,
                'body' => $body,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
        }
    }

    public function isWhatsAppConfigured(): bool
    {
        return (bool) config('netcontrol.whatsapp.enabled', false)
            && trim((string) config('netcontrol.whatsapp.api_url', '')) !== ''
            && trim((string) config('netcontrol.whatsapp.api_token', '')) !== '';
    }

    public function isTelegramConfigured(): bool
    {
        $channel = NotificationChannel::query()->where('type', 'telegram')->where('is_enabled', true)->first();
        if ($channel) {
            $cfg = $channel->getConfig();
            if (! empty($cfg['bot_token']) && ! empty($cfg['chat_id'])) {
                return true;
            }
        }

        return trim((string) config('netcontrol.telegram.bot_token', '')) !== ''
            && trim((string) config('netcontrol.telegram.chat_id', '')) !== '';
    }

    /** @param array<string, scalar|null> $variables */
    public function renderTemplate(string $template, array $variables): string
    {
        $rendered = $template;
        foreach ($variables as $key => $value) {
            $rendered = str_replace('{'.$key.'}', (string) ($value ?? ''), $rendered);
        }

        return $rendered;
    }

    public function normalizeIndonesianPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        return $digits;
    }

    /** @param array<string, scalar|null> $variables */
    protected function fallbackBody(string $eventKey, array $variables): string
    {
        $pairs = [];
        foreach ($variables as $k => $v) {
            $pairs[] = "{$k}: {$v}";
        }

        return '['.strtoupper($eventKey).'] NetControl NOC — '.implode(', ', $pairs);
    }
}
