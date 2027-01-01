<?php

namespace App\Services\Telegram;

use App\Models\TelegramLog;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Modular Laravel Http wrapper for Telegram Bot API.
 * Logs outbound actions cleanly to telegram_logs without ever leaking bot tokens.
 */
class TelegramApiClient
{
    public function __construct(
        protected TelegramConfigService $config,
    ) {}

    protected function endpoint(string $method): ?string
    {
        $token = $this->config->botToken();
        if ($token === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('netcontrol.telegram.api_base_url', 'https://api.telegram.org'), '/');

        return "{$baseUrl}/bot{$token}/{$method}";
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function request(string $method, array $params = [], ?string $chatId = null, string $eventType = 'api_call'): array
    {
        $url = $this->endpoint($method);
        if (! $url) {
            $this->logOutbound($chatId, $eventType, $method, ['error' => 'bot_token_unconfigured'], 'failed', 'Telegram Bot Token belum dikonfigurasi.');

            return ['ok' => false, 'description' => 'Telegram Bot Token belum dikonfigurasi.'];
        }

        try {
            $response = Http::timeout(12)
                ->connectTimeout(5)
                ->retry(1, 250, throw: false)
                ->post($url, $params);

            $json = $response->json();
            $ok = $response->successful() && is_array($json) && ! empty($json['ok']);

            $this->logOutbound(
                $chatId ?? (isset($params['chat_id']) ? (string) $params['chat_id'] : null),
                $eventType,
                $method,
                ['http_status' => $response->status(), 'ok' => $ok],
                $ok ? 'ok' : 'failed',
                $ok ? null : (string) ($json['description'] ?? 'HTTP '.$response->status())
            );

            return is_array($json) ? $json : ['ok' => false, 'description' => 'Invalid JSON response from Telegram.'];
        } catch (Throwable $e) {
            $this->logOutbound($chatId, $eventType, $method, ['exception' => class_basename($e)], 'failed', $e->getMessage());

            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    /** @param array<string, mixed>|null $replyMarkup */
    public function sendMessage(string|int $chatId, string $text, ?array $replyMarkup = null, string $parseMode = 'HTML'): array
    {
        $payload = [
            'chat_id' => (string) $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
            'disable_web_page_preview' => true,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        return $this->request('sendMessage', $payload, (string) $chatId, 'send_message');
    }

    /** @param array<string, mixed>|null $replyMarkup */
    public function editMessageText(string|int $chatId, int $messageId, string $text, ?array $replyMarkup = null, string $parseMode = 'HTML'): array
    {
        $payload = [
            'chat_id' => (string) $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => $parseMode,
            'disable_web_page_preview' => true,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        return $this->request('editMessageText', $payload, (string) $chatId, 'edit_message');
    }

    public function answerCallbackQuery(string $callbackQueryId, ?string $text = null, bool $showAlert = false): array
    {
        $payload = array_filter([
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
            'show_alert' => $showAlert ?: null,
        ], fn ($v) => $v !== null);

        return $this->request('answerCallbackQuery', $payload, null, 'answer_callback');
    }

    /**
     * Send photo by URL or Telegram file_id.
     *
     * @param  array<string, mixed>|null  $replyMarkup
     */
    public function sendPhotoByIdOrUrl(string|int $chatId, string $photoIdOrUrl, string $caption = '', ?array $replyMarkup = null, string $parseMode = 'HTML'): array
    {
        $payload = [
            'chat_id' => (string) $chatId,
            'photo' => $photoIdOrUrl,
            'caption' => $caption,
            'parse_mode' => $parseMode,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        return $this->request('sendPhoto', $payload, (string) $chatId, 'send_photo');
    }

    /**
     * Send binary PNG photo via multipart upload (used for dynamic server-side QRIS PNGs).
     *
     * @param  array<string, mixed>|null  $replyMarkup
     */
    public function sendPhotoBinary(
        string|int $chatId,
        string $pngBinary,
        string $filename = 'qris.png',
        string $caption = '',
        ?array $replyMarkup = null,
        string $parseMode = 'HTML'
    ): array {
        $url = $this->endpoint('sendPhoto');
        if (! $url) {
            $this->logOutbound((string) $chatId, 'send_photo_binary', 'sendPhoto', [], 'failed', 'Telegram Bot Token belum dikonfigurasi.');

            return ['ok' => false, 'description' => 'Telegram Bot Token belum dikonfigurasi.'];
        }

        try {
            $fields = [
                ['name' => 'chat_id', 'contents' => (string) $chatId],
                ['name' => 'caption', 'contents' => $caption],
                ['name' => 'parse_mode', 'contents' => $parseMode],
            ];

            if ($replyMarkup !== null) {
                $fields[] = ['name' => 'reply_markup', 'contents' => json_encode($replyMarkup)];
            }

            $response = Http::timeout(15)
                ->connectTimeout(5)
                ->attach('photo', $pngBinary, $filename)
                ->post($url, $fields);

            $json = $response->json();
            $ok = $response->successful() && is_array($json) && ! empty($json['ok']);

            $this->logOutbound(
                (string) $chatId,
                'send_photo_binary',
                'sendPhoto',
                ['filename' => $filename, 'bytes' => strlen($pngBinary), 'http_status' => $response->status()],
                $ok ? 'ok' : 'failed',
                $ok ? null : (string) ($json['description'] ?? 'HTTP '.$response->status())
            );

            return is_array($json) ? $json : ['ok' => false, 'description' => 'Invalid response from Telegram sendPhoto.'];
        } catch (Throwable $e) {
            $this->logOutbound((string) $chatId, 'send_photo_binary', 'sendPhoto', ['filename' => $filename], 'failed', $e->getMessage());

            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    /** @param array<string, mixed>|null $replyMarkup */
    public function sendDocumentById(string|int $chatId, string $documentFileId, string $caption = '', ?array $replyMarkup = null, string $parseMode = 'HTML'): array
    {
        $payload = [
            'chat_id' => (string) $chatId,
            'document' => $documentFileId,
            'caption' => $caption,
            'parse_mode' => $parseMode,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        return $this->request('sendDocument', $payload, (string) $chatId, 'send_document');
    }

    public function getMe(): array
    {
        $res = $this->request('getMe', [], null, 'get_me');
        if (! empty($res['ok']) && ! empty($res['result']['username'])) {
            $this->config->setBotUsername((string) $res['result']['username']);
        }

        return $res;
    }

    public function setWebhook(string $url, string $secretToken): array
    {
        return $this->request('setWebhook', [
            'url' => $url,
            'secret_token' => $secretToken,
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => false,
        ], null, 'set_webhook');
    }

    public function deleteWebhook(bool $dropPending = false): array
    {
        return $this->request('deleteWebhook', ['drop_pending_updates' => $dropPending], null, 'delete_webhook');
    }

    public function getWebhookInfo(): array
    {
        return $this->request('getWebhookInfo', [], null, 'get_webhook_info');
    }

    /** @param array<int, array{command: string, description: string}> $commands */
    public function setMyCommands(array $commands): array
    {
        return $this->request('setMyCommands', ['commands' => $commands], null, 'set_commands');
    }

    public function setChatMenuButtonWebApp(string $text, string $webAppUrl): array
    {
        return $this->request('setChatMenuButton', [
            'menu_button' => [
                'type' => 'web_app',
                'text' => $text,
                'web_app' => ['url' => $webAppUrl],
            ],
        ], null, 'set_menu_button');
    }

    protected function logOutbound(?string $chatId, string $eventType, string $action, array $summary, string $status, ?string $error): void
    {
        try {
            TelegramLog::query()->create([
                'direction' => 'outbound',
                'telegram_chat_id' => $chatId,
                'event_type' => $eventType,
                'command_or_action' => $action,
                'payload_summary' => $summary,
                'status' => $status,
                'error_message' => $error,
                'created_at' => now()->utc(),
            ]);
        } catch (Throwable) {
            // Never break bot flow if logging table is unavailable during early migration
        }
    }
}
