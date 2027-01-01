<?php

namespace App\Jobs;

use App\Models\TelegramUser;
use App\Services\Telegram\TelegramApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendTelegramBroadcastJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public string $messageText,
        public string $adminChatId,
    ) {}

    public function handle(TelegramApiClient $api): void
    {
        $recipients = TelegramUser::query()
            ->whereNotNull('family_member_id')
            ->where('notifications_enabled', true)
            ->pluck('telegram_chat_id');

        $sent = 0;
        $failed = 0;

        $body = "📢 <b>Pengumuman TRINET</b>\n\n".e($this->messageText);

        foreach ($recipients as $chatId) {
            $res = $api->sendMessage((string) $chatId, $body);
            if (! empty($res['ok'])) {
                $sent++;
            } else {
                $failed++;
            }
            usleep(60000); // ~16 msg/sec — safely below Telegram's 30 msg/sec flood limit
        }

        $api->sendMessage(
            $this->adminChatId,
            "✅ <b>Broadcast Selesai</b>\n• Terkirim: <b>{$sent}</b>\n• Gagal: <b>{$failed}</b>"
        );
    }
}
