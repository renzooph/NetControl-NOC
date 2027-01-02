<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FamilyInvoice;
use App\Models\PaymentGateway;
use App\Models\PaymentWebhookEvent;
use App\Models\VoucherOrder;
use App\Services\Family\FamilyBillingService;
use App\Services\Payment\Clients\MeldaPayApiClient;
use App\Services\Payment\QrisCheckoutService;
use App\Services\Security\AuditLogger;
use App\Services\Telegram\TelegramApiClient;
use App\Services\Telegram\TelegramConfigService;
use App\Support\Formatters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * MeldaPay Signed Webhook Endpoint (POST /api/webhooks/meldapay).
 *
 * Security & Reliability:
 * - CSRF-exempt API route.
 * - Verifies X-Signature header via HMAC-SHA256 on raw request body (hash_equals).
 * - Rejects invalid/missing signature or unconfigured secret with HTTP 401.
 * - 100% Idempotent via DB row locking (lockForUpdate) across both VoucherOrder & FamilyInvoice.
 * - Responds < 5s by queuing voucher router fulfillment asynchronously.
 */
class MeldaPayWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        MeldaPayApiClient $client,
        QrisCheckoutService $checkout,
        FamilyBillingService $familyBilling,
        AuditLogger $audit,
        TelegramConfigService $tgConfig,
        TelegramApiClient $tgApi,
    ): JsonResponse {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Signature', '');
        $gateway = PaymentGateway::query()->where('provider', 'meldapay')->first();

        $signatureValid = $client->verifyWebhookSignature($rawBody, $signature, $gateway);

        $decoded = json_decode($rawBody, true);
        $payload = is_array($decoded) ? $decoded : [];
        $event = (string) ($payload['event'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $invoiceId = trim((string) ($data['invoice_id'] ?? $data['withdraw_id'] ?? ''));

        $safeHeaders = collect($request->headers->all())
            ->except(['authorization', 'cookie'])
            ->map(fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v)
            ->all();

        $eventKey = $invoiceId !== ''
            ? "meldapay:{$event}:{$invoiceId}:".strtolower((string) ($data['status'] ?? ''))
            : 'meldapay:'.hash('sha256', $rawBody);

        if (! $signatureValid) {
            try {
                PaymentWebhookEvent::query()->firstOrCreate(
                    ['event_key' => 'rej:'.substr(hash('sha256', $eventKey.':'.$signature.':'.microtime(true)), 0, 64)],
                    [
                        'payment_gateway_id' => $gateway?->id,
                        'provider' => 'meldapay',
                        'order_code' => $invoiceId ?: null,
                        'signature_valid' => false,
                        'status' => 'rejected',
                        'error_message' => 'Invalid signature',
                        'raw_payload' => $rawBody,
                        'headers' => $safeHeaders,
                        'received_at' => now()->utc(),
                        'processed_at' => now()->utc(),
                    ]
                );
            } catch (Throwable) {
                // Never mask 401
            }

            $audit->log(
                action: 'payment.webhook_rejected',
                module: 'payment',
                description: "Rejected MeldaPay webhook due to invalid X-Signature (event={$event}, ref={$invoiceId}).",
                status: 'failed'
            );

            return response()->json(['ok' => false, 'error' => 'Invalid signature'], 401);
        }

        $webhookEvent = PaymentWebhookEvent::query()->firstOrCreate(
            ['event_key' => $eventKey],
            [
                'payment_gateway_id' => $gateway?->id,
                'provider' => 'meldapay',
                'order_code' => $invoiceId ?: null,
                'signature_valid' => true,
                'status' => 'received',
                'raw_payload' => $rawBody,
                'headers' => $safeHeaders,
                'received_at' => now()->utc(),
            ]
        );

        // Handle deposit.paid (status === 'paid')
        if ($event === 'deposit.paid' && strtolower((string) ($data['status'] ?? '')) === 'paid' && $invoiceId !== '') {
            // 1. Check VoucherOrder by gateway_reference
            $order = VoucherOrder::query()->where('gateway_reference', $invoiceId)->first();
            if ($order) {
                $res = $checkout->settleExternalPayment($order, $data, 'meldapay', asyncFulfill: true);
                $webhookEvent->forceFill([
                    'order_code' => $order->order_code,
                    'status' => $res['already_paid'] ? 'duplicate' : 'processed',
                    'processed_at' => now()->utc(),
                ])->save();

                return response()->json([
                    'ok' => true,
                    'type' => 'voucher_order',
                    'order_code' => $order->order_code,
                    'idempotent' => $res['already_paid'],
                ]);
            }

            // 2. Check FamilyInvoice by gateway_reference
            $invoice = FamilyInvoice::query()->where('gateway_reference', $invoiceId)->first();
            if ($invoice) {
                $res = $familyBilling->settleExternalPayment($invoice, $data, 'meldapay');
                $webhookEvent->forceFill([
                    'order_code' => $invoice->invoice_number,
                    'status' => $res['already_paid'] ? 'duplicate' : 'processed',
                    'processed_at' => now()->utc(),
                ])->save();

                return response()->json([
                    'ok' => true,
                    'type' => 'family_invoice',
                    'invoice_number' => $invoice->invoice_number,
                    'idempotent' => $res['already_paid'],
                ]);
            }

            $webhookEvent->forceFill([
                'status' => 'processed',
                'error_message' => "Invoice {$invoiceId} not matched to local VoucherOrder or FamilyInvoice.",
                'processed_at' => now()->utc(),
            ])->save();

            return response()->json(['ok' => true, 'matched' => false]);
        }

        // Handle withdraw.success & withdraw.failed
        if (in_array($event, ['withdraw.success', 'withdraw.failed'], true)) {
            $isSuccess = $event === 'withdraw.success';
            $amount = isset($data['amount']) ? (int) round((float) $data['amount']) : 0;
            $fee = isset($data['fee']) ? (int) round((float) $data['fee']) : 0;
            $reason = (string) ($data['reason'] ?? $data['message'] ?? '');

            $audit->log(
                action: "meldapay.{$event}",
                module: 'payment',
                description: "MeldaPay {$event} ref={$invoiceId} amount=".Formatters::rupiah($amount)." fee=".Formatters::rupiah($fee).($reason !== '' ? " ({$reason})" : ''),
                status: $isSuccess ? 'success' : 'failed',
            );

            if ($tgConfig->isAdminAlertsEnabled() && $tgConfig->hasBotToken()) {
                $icon = $isSuccess ? '💸' : '⚠️';
                $title = $isSuccess ? 'Penarikan Saldo MeldaPay Berhasil' : 'Penarikan Saldo MeldaPay Gagal';
                $msg = "{$icon} <b>{$title}</b>\n\n"
                    .($invoiceId !== '' ? "• Referensi: <code>".e($invoiceId)."</code>\n" : '')
                    .'• Nominal: <b>'.Formatters::rupiah($amount)."</b>\n"
                    .'• Biaya: <b>'.Formatters::rupiah($fee)."</b>"
                    .($reason !== '' ? "\n• Keterangan: ".e($reason) : '');

                foreach ($tgConfig->adminChatIds() as $adminChatId) {
                    try {
                        $tgApi->sendMessage($adminChatId, $msg);
                    } catch (Throwable) {
                        // Never fail webhook because of Telegram delivery
                    }
                }
            }

            $webhookEvent->forceFill([
                'status' => 'processed',
                'processed_at' => now()->utc(),
            ])->save();

            return response()->json(['ok' => true, 'event' => $event]);
        }

        $webhookEvent->forceFill([
            'status' => 'processed',
            'processed_at' => now()->utc(),
        ])->save();

        return response()->json(['ok' => true, 'event' => $event ?: 'ignored']);
    }
}
