<?php

namespace App\Services\Payment;

use App\Jobs\FulfillVoucherOrderJob;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhookEvent;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherActivityLog;
use App\Models\VoucherOrder;
use App\Models\VoucherOrderItem;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Models\VoucherSaleItem;
use App\Services\Notification\NotificationCenterService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use App\Services\Voucher\VoucherGeneratorService;
use App\Services\Voucher\VoucherSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class QrisCheckoutService
{
    public function __construct(
        protected PaymentGatewayManager $gatewayManager,
        protected RouterProviderManager $routerManager,
        protected VoucherGeneratorService $generator,
        protected VoucherSyncService $syncService,
        protected NotificationCenterService $notifications,
        protected AuditLogger $audit,
    ) {}

    /**
     * Create a new self-service QRIS order inside a DB transaction (idempotent).
     * Returns ['order' => VoucherOrder, 'lookup_pin' => string].
     *
     * @return array{order: VoucherOrder, lookup_pin: string}
     */
    public function createOrder(
        VoucherProfile $profile,
        int $quantity = 1,
        ?string $customerWhatsapp = null,
        ?PaymentGateway $gateway = null,
        ?string $idempotencyKey = null,
        ?Router $router = null
    ): array {
        if (! $profile->is_active || ! $profile->is_public_qris || $profile->is_archived) {
            throw new InvalidArgumentException('Selected voucher package is not available for public QRIS purchase.');
        }

        if ($quantity < 1 || $quantity > 10) {
            throw new InvalidArgumentException('Self-service order quantity must be between 1 and 10.');
        }

        $router = $router ?? $profile->router ?? $this->routerManager->primaryRouter();
        $isSimMode = $this->routerManager->isSimulationActive($router);
        $gateway = $gateway ?? $this->gatewayManager->resolveDefaultGateway(allowSandboxFallback: $isSimMode);

        if (! $gateway) {
            throw new RuntimeException('No active & configured QRIS payment gateway is available. Please contact the network administrator.');
        }

        $adapter = $this->gatewayManager->adapter($gateway->provider);
        if (! $adapter->isConfigured($gateway)) {
            throw new RuntimeException("Payment gateway {$gateway->display_name} is not configured yet.");
        }

        $amountIdr = (int) $profile->price_idr * $quantity;
        if ($amountIdr < (int) $gateway->min_amount_idr || $amountIdr > (int) $gateway->max_amount_idr) {
            throw new InvalidArgumentException(
                "Order amount Rp".number_format($amountIdr, 0, ',', '.')
                ." is outside gateway limits (Rp".number_format($gateway->min_amount_idr, 0, ',', '.')
                ." – Rp".number_format($gateway->max_amount_idr, 0, ',', '.').').'
            );
        }

        $lookupPin = (string) random_int(100000, 999999);
        $cleanWhatsapp = $customerWhatsapp ? preg_replace('/\D+/', '', $customerWhatsapp) : null;
        $feeIdr = $gateway->calculateFee($amountIdr);
        $isSimulated = $isSimMode || $gateway->provider === 'sandbox' || $gateway->environment !== 'production';

        $order = DB::transaction(function () use (
            $profile, $quantity, $cleanWhatsapp, $gateway, $router, $idempotencyKey, $amountIdr, $feeIdr, $lookupPin, $isSimulated
        ) {
            if ($idempotencyKey) {
                $existing = VoucherOrder::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $orderCode = 'ORD-'.now()->format('YmdHis').'-'.strtoupper(Str::random(5));

            $order = VoucherOrder::query()->create([
                'order_code' => $orderCode,
                'lookup_token_hash' => hash('sha256', $orderCode.'|'.$lookupPin),
                'idempotency_key' => $idempotencyKey,
                'voucher_profile_id' => $profile->id,
                'router_id' => $router?->id,
                'payment_gateway_id' => $gateway->id,
                'quantity' => $quantity,
                'customer_whatsapp' => $cleanWhatsapp ?: null,
                'amount_idr' => $amountIdr,
                'gateway_fee_idr' => $feeIdr,
                'currency' => 'IDR',
                'payment_status' => 'pending',
                'fulfillment_status' => 'pending',
                'expires_at' => now()->utc()->addMinutes((int) config('netcontrol.hotspot.order_expiry_minutes', 15)),
                'is_simulated' => $isSimulated,
            ]);

            for ($i = 0; $i < $quantity; $i++) {
                VoucherOrderItem::query()->create([
                    'voucher_order_id' => $order->id,
                    'voucher_profile_id' => $profile->id,
                    'unit_price_idr' => (int) $profile->price_idr,
                ]);
            }

            return $order;
        });

        // Call external/sandbox payment gateway to generate QRIS
        $invoice = $adapter->createQrisInvoice($gateway, $order->loadMissing('profile'));

        PaymentTransaction::query()->create([
            'voucher_order_id' => $order->id,
            'payment_gateway_id' => $gateway->id,
            'gateway_provider' => $gateway->provider,
            'external_id' => $invoice->gatewayReference,
            'amount_idr' => $order->amount_idr,
            'currency' => 'IDR',
            'status' => $invoice->success ? 'pending' : 'failed',
            'request_payload' => ['order_code' => $order->order_code, 'amount_idr' => $order->amount_idr],
            'response_payload' => $invoice->rawResponse,
            'is_simulated' => $isSimulated || $invoice->isSimulated,
        ]);

        if (! $invoice->success) {
            $order->forceFill([
                'payment_status' => 'failed',
                'fulfillment_error' => $invoice->errorMessage,
            ])->save();

            throw new RuntimeException($invoice->errorMessage ?: 'Failed to generate QRIS invoice.');
        }

        $order->forceFill([
            'gateway_reference' => $invoice->gatewayReference,
            'qris_payload' => $invoice->qrisPayload,
            'qris_image_url' => $invoice->qrisImageUrl,
            'is_simulated' => $isSimulated || $invoice->isSimulated,
        ])->save();

        return ['order' => $order->fresh(['profile', 'gateway']), 'lookup_pin' => $lookupPin];
    }

    /**
     * Securely verify & process incoming payment gateway webhook.
     * Strict checks: signature, duplicate idempotency, order existence, amount, currency IDR, merchant.
     * Dispatches asynchronous fulfillment job for fast webhook response.
     *
     * @return array{http_status: int, status: string, message: string}
     */
    public function handleWebhook(string $provider, Request $request): array
    {
        $gateway = PaymentGateway::query()->where('provider', $provider)->first();
        if (! $gateway) {
            return ['http_status' => 404, 'status' => 'rejected', 'message' => 'Unknown payment provider.'];
        }

        $adapter = $this->gatewayManager->adapter($provider);
        $verification = $adapter->verifyWebhook($gateway, $request);

        $eventKey = $verification->eventKey ?: ($provider.':'.hash('sha256', $request->getContent()));

        // Safe filtered headers (strip auth/cookie)
        $safeHeaders = collect($request->headers->all())
            ->except(['authorization', 'cookie'])
            ->map(fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v)
            ->all();

        // Idempotency / duplicate webhook check
        $existingEvent = PaymentWebhookEvent::query()->where('event_key', $eventKey)->first();
        if ($existingEvent && $existingEvent->status === 'processed') {
            return ['http_status' => 200, 'status' => 'duplicate', 'message' => 'Webhook already processed (idempotent).'];
        }

        $webhookEvent = $existingEvent ?? PaymentWebhookEvent::query()->create([
            'payment_gateway_id' => $gateway->id,
            'provider' => $provider,
            'event_key' => $eventKey,
            'order_code' => $verification->orderCode,
            'signature_valid' => $verification->signatureValid,
            'status' => 'received',
            'raw_payload' => $request->getContent() ?: json_encode($request->all()),
            'headers' => $safeHeaders,
            'received_at' => now()->utc(),
        ]);

        if (! $verification->signatureValid) {
            $webhookEvent->forceFill([
                'status' => 'rejected',
                'error_message' => $verification->errorMessage ?: 'Invalid webhook signature.',
                'processed_at' => now()->utc(),
            ])->save();

            $this->audit->log(
                action: 'payment.webhook_rejected',
                module: 'payment',
                description: "Rejected {$provider} webhook due to invalid signature (order={$verification->orderCode}).",
                target: $webhookEvent,
                status: 'failed'
            );

            return ['http_status' => 401, 'status' => 'rejected', 'message' => 'Invalid signature.'];
        }

        $order = VoucherOrder::query()->where('order_code', $verification->orderCode)->first();
        if (! $order) {
            $webhookEvent->forceFill([
                'status' => 'rejected',
                'error_message' => "Order {$verification->orderCode} not found.",
                'processed_at' => now()->utc(),
            ])->save();

            return ['http_status' => 404, 'status' => 'rejected', 'message' => 'Order not found.'];
        }

        // Strict validation: Currency IDR, Amount match, Merchant ID match (if provided)
        if (strtoupper($verification->currency) !== 'IDR') {
            $webhookEvent->forceFill(['status' => 'rejected', 'error_message' => "Invalid currency {$verification->currency}."])->save();

            return ['http_status' => 422, 'status' => 'rejected', 'message' => 'Invalid currency.'];
        }

        if ($verification->amountIdr === null || $verification->amountIdr !== (int) $order->amount_idr) {
            $webhookEvent->forceFill([
                'status' => 'rejected',
                'error_message' => "Amount mismatch: webhook={$verification->amountIdr}, expected={$order->amount_idr}.",
            ])->save();

            return ['http_status' => 422, 'status' => 'rejected', 'message' => 'Amount mismatch.'];
        }

        if ($gateway->merchant_id && $verification->merchantId && $verification->merchantId !== $gateway->merchant_id) {
            $webhookEvent->forceFill([
                'status' => 'rejected',
                'error_message' => 'Merchant ID mismatch.',
            ])->save();

            return ['http_status' => 422, 'status' => 'rejected', 'message' => 'Merchant ID mismatch.'];
        }

        if ($verification->normalizedStatus === 'paid') {
            $shouldFulfill = DB::transaction(function () use ($order, $gateway, $verification) {
                /** @var VoucherOrder $locked */
                $locked = VoucherOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($locked->payment_status === 'paid' && $locked->fulfillment_status === 'fulfilled') {
                    return false;
                }

                $locked->forceFill([
                    'payment_status' => 'paid',
                    'paid_at' => $locked->paid_at ?? now()->utc(),
                    'gateway_reference' => $verification->gatewayReference ?? $locked->gateway_reference,
                ])->save();

                PaymentTransaction::query()->create([
                    'voucher_order_id' => $locked->id,
                    'payment_gateway_id' => $gateway->id,
                    'gateway_provider' => $gateway->provider,
                    'external_id' => $verification->gatewayReference,
                    'amount_idr' => $locked->amount_idr,
                    'currency' => 'IDR',
                    'status' => 'paid',
                    'response_payload' => $verification->rawData,
                    'verified_at' => now()->utc(),
                    'is_simulated' => $locked->is_simulated,
                ]);

                return true;
            });

            $webhookEvent->forceFill([
                'status' => 'processed',
                'processed_at' => now()->utc(),
            ])->save();

            if ($shouldFulfill) {
                $this->notifications->notify('qris_paid', [
                    'order_code' => $order->order_code,
                    'package' => $order->profile?->name ?? '-',
                    'amount' => 'Rp'.number_format($order->amount_idr, 0, ',', '.'),
                ]);

                FulfillVoucherOrderJob::dispatch($order->id);
            }

            return ['http_status' => 200, 'status' => 'processed', 'message' => 'Payment verified and fulfillment queued.'];
        }

        if (in_array($verification->normalizedStatus, ['expired', 'failed', 'refunded'], true)) {
            $order->forceFill(['payment_status' => $verification->normalizedStatus])->save();
            $this->notifications->notify('payment_failed', [
                'order_code' => $order->order_code,
                'status' => strtoupper($verification->normalizedStatus),
            ]);
        }

        $webhookEvent->forceFill(['status' => 'processed', 'processed_at' => now()->utc()])->save();

        return ['http_status' => 200, 'status' => 'processed', 'message' => "Webhook processed ({$verification->normalizedStatus})."];
    }

    /**
     * Admin manual confirmation for Manual QRIS orders (requires authenticated admin).
     */
    public function confirmManualPayment(VoucherOrder $order, User $actor): VoucherOrder
    {
        if ($order->payment_status === 'paid' && $order->fulfillment_status === 'fulfilled') {
            return $order;
        }

        DB::transaction(function () use ($order) {
            /** @var VoucherOrder $locked */
            $locked = VoucherOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'payment_status' => 'paid',
                'paid_at' => $locked->paid_at ?? now()->utc(),
            ])->save();
        });

        $this->audit->log(
            action: 'payment.manual_confirmed',
            module: 'payment',
            description: "Admin {$actor->name} confirmed manual QRIS payment for order {$order->order_code}.",
            target: $order,
            actor: $actor
        );

        return $this->fulfillOrder($order->fresh());
    }

    /**
     * Atomically lock and fulfill a paid order:
     * Generates vouchers, creates users on MikroTik, verifies creation, records VoucherSale,
     * and notifies customer/admin. On router failure, keeps payment_status=paid and marks
     * fulfillment_status=failed so it can be retried cleanly without double charging.
     */
    public function fulfillOrder(VoucherOrder $order): VoucherOrder
    {
        $claimed = DB::transaction(function () use ($order) {
            /** @var VoucherOrder $locked */
            $locked = VoucherOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status !== 'paid') {
                return null;
            }

            if ($locked->fulfillment_status === 'fulfilled' || $locked->fulfillment_status === 'processing') {
                return null;
            }

            $locked->forceFill([
                'fulfillment_status' => 'processing',
                'fulfillment_attempts' => (int) $locked->fulfillment_attempts + 1,
                'fulfillment_error' => null,
            ])->save();

            return $locked;
        });

        if (! $claimed) {
            return $order->fresh(['items.voucher']);
        }

        $claimed->load(['profile', 'router', 'items.voucher']);
        $profile = $claimed->profile;
        $router = $claimed->router ?? $profile->router ?? $this->routerManager->primaryRouter();

        try {
            $vouchers = collect();

            foreach ($claimed->items as $item) {
                $voucher = $item->voucher;

                if (! $voucher) {
                    $voucher = $this->generator->createSingleVoucher(
                        profile: $profile,
                        router: $router,
                        comment: "qris:{$claimed->order_code}",
                        isSimulated: $claimed->is_simulated,
                        stockStatus: 'reserved',
                    );
                    $item->forceFill(['voucher_id' => $voucher->id])->save();
                }

                // Sync & verify on MikroTik BEFORE releasing voucher to customer
                if ($voucher->sync_status !== 'synced') {
                    $syncRes = $this->syncService->syncVoucher($voucher);
                    if (! $syncRes['success']) {
                        throw new RuntimeException('MikroTik sync failed: '.$syncRes['message']);
                    }
                    $voucher->refresh();
                }

                $vouchers->push($voucher);
            }

            // All vouchers verified on MikroTik — finalize sale & release vouchers
            DB::transaction(function () use ($claimed, $vouchers, $profile, $router) {
                $saleNumber = 'QR-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));
                $gross = (int) $claimed->amount_idr;
                $cost = (int) $profile->cost_price_idr * $claimed->quantity;
                $fee = (int) $claimed->gateway_fee_idr;

                $sale = VoucherSale::query()->firstOrCreate(
                    ['idempotency_key' => "order:{$claimed->order_code}"],
                    [
                        'sale_number' => $saleNumber,
                        'voucher_profile_id' => $profile->id,
                        'router_id' => $router?->id,
                        'channel' => 'qris',
                        'payment_method' => $claimed->gateway?->provider === 'manual_qris' ? 'qris_manual' : 'qris_auto',
                        'voucher_order_id' => $claimed->id,
                        'customer_phone' => $claimed->customer_whatsapp,
                        'quantity' => $claimed->quantity,
                        'unit_price_idr' => (int) $profile->price_idr,
                        'gross_amount_idr' => $gross,
                        'cost_amount_idr' => $cost,
                        'gateway_fee_idr' => $fee,
                        'discount_idr' => 0,
                        'commission_idr' => 0,
                        'net_profit_idr' => $gross - $cost - $fee,
                        'status' => 'completed',
                        'is_simulated' => $claimed->is_simulated,
                        'sold_at' => $claimed->paid_at ?? now()->utc(),
                    ]
                );

                foreach ($vouchers as $voucher) {
                    $voucher->forceFill([
                        'stock_status' => 'sold',
                        'sold_at' => $claimed->paid_at ?? now()->utc(),
                    ])->save();

                    VoucherSaleItem::query()->firstOrCreate(
                        ['voucher_sale_id' => $sale->id, 'voucher_id' => $voucher->id],
                        [
                            'unit_price_idr' => (int) $profile->price_idr,
                            'cost_price_idr' => (int) $profile->cost_price_idr,
                        ]
                    );

                    VoucherActivityLog::query()->create([
                        'voucher_id' => $voucher->id,
                        'event_type' => 'qris_fulfilled',
                        'description' => "Fulfilled for QRIS Order {$claimed->order_code} on router {$router?->name}.",
                        'occurred_at' => now()->utc(),
                    ]);
                }

                $claimed->forceFill([
                    'fulfillment_status' => 'fulfilled',
                    'fulfilled_at' => now()->utc(),
                    'fulfillment_error' => null,
                ])->save();
            });

            // Auto-deliver voucher to Telegram buyer if order originated from Telegram Bot
            try {
                app(\App\Services\Telegram\Handlers\CustomerVoucherHandler::class)->notifyBuyerOrderFulfilled($claimed->fresh(['profile', 'items.voucher']));
            } catch (Throwable) {
                // Never break fulfillment if Telegram delivery fails
            }

            if ($claimed->customer_whatsapp) {
                $firstVoucher = $vouchers->first();
                $this->notifications->notify('voucher_sold', [
                    'sale_number' => $claimed->order_code,
                    'package' => $profile->name,
                    'qty' => $claimed->quantity,
                    'total' => 'Rp'.number_format($claimed->amount_idr, 0, ',', '.'),
                    'channel' => 'QRIS',
                    'voucher_code' => $firstVoucher?->username ?? '-',
                ], $claimed->customer_whatsapp);
            }

            return $claimed->fresh(['items.voucher']);
        } catch (Throwable $e) {
            // Payment remains PAID; fulfillment marked FAILED for safe retry
            $claimed->forceFill([
                'fulfillment_status' => 'failed',
                'fulfillment_error' => $e->getMessage(),
            ])->save();

            $this->notifications->notify('fulfillment_failed', [
                'order_code' => $claimed->order_code,
                'error' => $e->getMessage(),
            ]);

            return $claimed->fresh(['items.voucher']);
        }
    }

    /**
     * Secure customer order lookup: requires BOTH order_code AND verification (lookup PIN or matching last-4 WhatsApp + order_code).
     * Never returns vouchers using WhatsApp number alone!
     */
    public function lookupOrder(string $orderCode, string $verificationSecret): ?VoucherOrder
    {
        $orderCode = strtoupper(trim($orderCode));
        $verificationSecret = trim($verificationSecret);

        if ($orderCode === '' || $verificationSecret === '') {
            return null;
        }

        $order = VoucherOrder::query()
            ->where('order_code', $orderCode)
            ->with(['profile', 'gateway', 'items.voucher'])
            ->first();

        if (! $order) {
            return null;
        }

        // Verify via 6-digit lookup PIN hash
        $pinHash = hash('sha256', $order->order_code.'|'.$verificationSecret);
        if (hash_equals($order->lookup_token_hash, $pinHash)) {
            return $order;
        }

        // Or verify via exact matching customer WhatsApp number (normalized)
        $cleanInputPhone = preg_replace('/\D+/', '', $verificationSecret) ?? '';
        if ($order->customer_whatsapp && strlen($cleanInputPhone) >= 8 && hash_equals($order->customer_whatsapp, $cleanInputPhone)) {
            return $order;
        }

        return null;
    }

    /**
     * Expire pending orders whose expiry timestamp has passed.
     */
    public function expirePendingOrders(): int
    {
        return VoucherOrder::query()
            ->where('payment_status', 'pending')
            ->where('expires_at', '<', now()->utc())
            ->update(['payment_status' => 'expired']);
    }
}
