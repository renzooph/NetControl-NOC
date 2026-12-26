<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [ApiController::class, 'health'])->name('api.health');

    // Payment Gateway Signed Webhook Receiver (Signature verified, Idempotent, Rate-Limited)
    Route::post('/webhooks/payment/{provider}', PaymentWebhookController::class)
        ->middleware('throttle:120,1')
        ->name('api.webhooks.payment');

    Route::middleware(['auth:sanctum', 'active', 'throttle:60,1'])->group(function () {
        Route::get('/status', [ApiController::class, 'status'])
            ->middleware('permission:dashboard.view')
            ->name('api.status');

        Route::get('/clients', [ApiController::class, 'clients'])
            ->middleware('permission:clients.view')
            ->name('api.clients');

        Route::get('/analytics', [ApiController::class, 'analytics'])
            ->middleware('permission:analytics.view')
            ->name('api.analytics');

        Route::get('/alerts', [ApiController::class, 'alerts'])
            ->middleware('permission:alerts.view')
            ->name('api.alerts');

        Route::post('/monitoring/poll', [ApiController::class, 'triggerPoll'])
            ->middleware('permission:monitoring.poll')
            ->name('api.monitoring.poll');
    });
});
