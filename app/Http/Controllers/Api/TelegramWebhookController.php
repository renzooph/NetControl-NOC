<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Telegram\TelegramBotService;
use App\Services\Telegram\TelegramConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramConfigService $config, TelegramBotService $bot): JsonResponse
    {
        $expectedSecret = $config->webhookSecret();
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expectedSecret === '' || $providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json(['ok' => false, 'message' => 'Forbidden: invalid webhook secret token.'], 403);
        }

        $payload = $request->all();
        if (! is_array($payload) || empty($payload)) {
            return response()->json(['ok' => true, 'message' => 'Empty update ignored.']);
        }

        $bot->handleUpdate($payload);

        return response()->json(['ok' => true]);
    }
}
