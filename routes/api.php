<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\MeldaPayWebhookController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\TelegramWebhookController;
use App\Http\Controllers\Api\TrinetApiController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Telegram Bot Webhook (X-Telegram-Bot-Api-Secret-Token verified, CSRF exempt)
Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:180,1')
    ->name('api.telegram.webhook');

// MeldaPay Signed Webhook (X-Signature HMAC-SHA256 verified on raw body, CSRF exempt)
Route::post('/webhooks/meldapay', MeldaPayWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:180,1')
    ->name('api.webhooks.meldapay');

Route::prefix('v1')->group(function () {
    Route::get('/health', [ApiController::class, 'health'])->name('api.health');

    // Public Storefront & Future TRINET Mobile App API v1
    Route::get('/public/packages', [TrinetApiController::class, 'publicPackages'])
        ->middleware('throttle:60,1')
        ->name('api.public.packages');

    Route::post('/member/auth', [TrinetApiController::class, 'memberAuth'])
        ->middleware('throttle:15,1')
        ->name('api.member.auth');

    Route::get('/member/status', [TrinetApiController::class, 'memberStatus'])
        ->middleware('throttle:60,1')
        ->name('api.member.status');

    Route::post('/member/invoices/{invoice}/pay', [TrinetApiController::class, 'payMemberInvoice'])
        ->middleware('throttle:20,1')
        ->name('api.member.invoices.pay');

    // Named Production Payment Gateway Webhooks (Duitku & DOKU — routes both Family Invoices & Voucher Orders)
    Route::post('/webhooks/duitku', fn (\Illuminate\Http\Request $r, \App\Services\Family\FamilyBillingService $f, \App\Services\Payment\QrisCheckoutService $q) => app(TrinetApiController::class)->handleNamedWebhook('duitku', $r, $f, $q))
        ->middleware('throttle:120,1')
        ->name('api.webhooks.duitku');

    Route::post('/webhooks/doku', fn (\Illuminate\Http\Request $r, \App\Services\Family\FamilyBillingService $f, \App\Services\Payment\QrisCheckoutService $q) => app(TrinetApiController::class)->handleNamedWebhook('doku', $r, $f, $q))
        ->middleware('throttle:120,1')
        ->name('api.webhooks.doku');

    // Generic Payment Gateway Signed Webhook Receiver (Midtrans, Tripay, Sandbox, etc.)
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
