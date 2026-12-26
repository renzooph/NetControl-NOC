<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payment\QrisCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __invoke(string $provider, Request $request, QrisCheckoutService $checkout): JsonResponse
    {
        $result = $checkout->handleWebhook(strtolower($provider), $request);

        return response()->json([
            'status' => $result['status'],
            'message' => $result['message'],
        ], $result['http_status']);
    }
}
