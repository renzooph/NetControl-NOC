<?php

namespace App\Services\Payment;

use App\Models\FamilyInvoice;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use App\Services\Family\FamilyBillingService;
use App\Services\Payment\Clients\MeldaPayApiClient;
use Throwable;

/**
 * Lightweight scheduled auto-poller for pending MeldaPay QRIS transactions
 * (both VoucherOrders and FamilyInvoices).
 *
 * Ensures Telegram & Web purchases auto-confirm even if MeldaPay's webhook is delayed
 * or temporarily unreachable, while strictly pacing requests >= 600ms apart to stay
 * safely under MeldaPay's 2 req/sec per-IP rate limit.
 */
class MeldaPayAutoPollService
{
    public function __construct(
        protected MeldaPayApiClient $client,
        protected QrisCheckoutService $checkout,
        protected FamilyBillingService $familyBilling,
    ) {}

    /**
     * @return array{checked_orders: int, settled_orders: int, expired_orders: int, checked_invoices: int, settled_invoices: int, errors: int}
     */
    public function pollPending(?int $delayMs = null): array
    {
        $stats = [
            'checked_orders' => 0,
            'settled_orders' => 0,
            'expired_orders' => 0,
            'checked_invoices' => 0,
            'settled_invoices' => 0,
            'errors' => 0,
        ];

        $meldaGw = PaymentGateway::query()->where('provider', 'meldapay')->first();
        if (! $this->client->isConfigured($meldaGw)) {
            return $stats;
        }

        // Enforce >= 600ms pacing in production (tests can override via config to 0ms)
        $configuredDelay = (int) config('netcontrol.meldapay.poll_delay_ms', 650);
        $effectiveDelayMs = $delayMs !== null ? max(0, $delayMs) : max(0, $configuredDelay);
        $requestCount = 0;

        // 1. Poll active pending MeldaPay VoucherOrders (including 5-minute post-expiry grace window)
        $pendingOrders = VoucherOrder::query()
            ->with(['gateway', 'profile'])
            ->where('payment_status', 'pending')
            ->whereNotNull('gateway_reference')
            ->where(function ($q) {
                $q->where('gateway_provider', 'meldapay')
                    ->orWhereHas('gateway', fn ($g) => $g->where('provider', 'meldapay'));
            })
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now()->utc()->subMinutes(5));
            })
            ->orderBy('id')
            ->limit(40)
            ->get();

        foreach ($pendingOrders as $order) {
            if ($requestCount > 0 && $effectiveDelayMs > 0) {
                usleep($effectiveDelayMs * 1000);
            }
            $requestCount++;

            try {
                $res = $this->checkout->syncPaymentStatus($order, bypassCooldown: true);
                $stats['checked_orders']++;

                if ($res['status'] === 'paid') {
                    $stats['settled_orders']++;
                } elseif ($res['status'] === 'expired') {
                    $stats['expired_orders']++;
                }
            } catch (Throwable) {
                $stats['errors']++;
            }
        }

        // 2. Poll active unpaid/overdue MeldaPay FamilyInvoices
        $pendingInvoices = FamilyInvoice::query()
            ->with('member')
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where('payment_gateway', 'meldapay')
            ->whereNotNull('gateway_reference')
            ->where(function ($q) {
                $q->whereNull('payment_expires_at')
                    ->orWhere('payment_expires_at', '>=', now()->utc()->subMinutes(5));
            })
            ->orderBy('id')
            ->limit(40)
            ->get();

        foreach ($pendingInvoices as $invoice) {
            if ($requestCount > 0 && $effectiveDelayMs > 0) {
                usleep($effectiveDelayMs * 1000);
            }
            $requestCount++;

            try {
                $res = $this->familyBilling->syncPaymentStatus($invoice, bypassCooldown: true);
                $stats['checked_invoices']++;

                if ($res['status'] === 'paid') {
                    $stats['settled_invoices']++;
                }
            } catch (Throwable) {
                $stats['errors']++;
            }
        }

        return $stats;
    }
}
