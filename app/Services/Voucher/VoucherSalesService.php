<?php

namespace App\Services\Voucher;

use App\Models\CashierSession;
use App\Models\Reseller;
use App\Models\ResellerInventory;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherActivityLog;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Models\VoucherSaleItem;
use App\Services\Notification\NotificationCenterService;
use App\Services\Reseller\ResellerWalletService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class VoucherSalesService
{
    public function __construct(
        protected VoucherGeneratorService $generator,
        protected VoucherSyncService $syncService,
        protected ResellerWalletService $walletService,
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
        protected NotificationCenterService $notifications,
    ) {}

    /**
     * Execute an atomic voucher sale (Admin, Cashier POS, Reseller Prepaid/Stock, or QRIS).
     * Never double-sells a voucher and ensures MikroTik account creation before issuing active vouchers.
     *
     * @param  array<string, mixed>  $params
     */
    public function sell(VoucherProfile $profile, int $quantity, array $params = [], ?User $actor = null): VoucherSale
    {
        if ($quantity < 1 || $quantity > 50) {
            throw new InvalidArgumentException('Sale quantity must be between 1 and 50 vouchers per transaction.');
        }

        $channel = (string) ($params['channel'] ?? 'cashier'); // admin, cashier, reseller, qris
        $paymentMethod = (string) ($params['payment_method'] ?? 'cash'); // cash, bank_transfer, qris_manual, qris_auto, reseller_wallet
        $idempotencyKey = isset($params['idempotency_key']) ? (string) $params['idempotency_key'] : null;
        $discountIdr = max(0, (int) ($params['discount_idr'] ?? 0));
        $gatewayFeeIdr = max(0, (int) ($params['gateway_fee_idr'] ?? 0));
        $customerName = isset($params['customer_name']) ? trim((string) $params['customer_name']) : null;
        $customerPhone = isset($params['customer_phone']) ? trim((string) $params['customer_phone']) : null;
        $voucherOrderId = isset($params['voucher_order_id']) ? (int) $params['voucher_order_id'] : null;

        /** @var Reseller|null $reseller */
        $reseller = $params['reseller'] ?? ($channel === 'reseller' && $actor ? $actor->reseller : null);
        /** @var Router|null $router */
        $router = $params['router'] ?? $profile->router ?? $this->routerManager->primaryRouter();
        $isSimulated = (bool) ($params['is_simulated'] ?? $this->routerManager->isSimulationActive($router));
        $syncNow = (bool) ($params['sync_to_router'] ?? true);

        if ($idempotencyKey) {
            $existing = VoucherSale::query()->where('idempotency_key', $idempotencyKey)->with(['items.voucher', 'profile'])->first();
            if ($existing) {
                return $existing;
            }
        }

        if ($channel === 'reseller' && (! $reseller || ! $reseller->is_active)) {
            throw new RuntimeException('Active reseller account is required for reseller sales.');
        }

        $unitPrice = $channel === 'reseller' ? (int) $profile->reseller_price_idr : (int) $profile->price_idr;
        $grossAmount = $unitPrice * $quantity;
        $costAmount = (int) $profile->cost_price_idr * $quantity;
        $commissionIdr = ($channel === 'reseller' && $reseller && $reseller->commission_percent > 0)
            ? (int) round($grossAmount * ($reseller->commission_percent / 100))
            : 0;
        $netProfit = $grossAmount - $costAmount - $gatewayFeeIdr - $discountIdr - $commissionIdr;

        $sale = DB::transaction(function () use (
            $profile, $quantity, $channel, $paymentMethod, $idempotencyKey,
            $discountIdr, $gatewayFeeIdr, $customerName, $customerPhone, $voucherOrderId,
            $reseller, $router, $isSimulated, $unitPrice, $grossAmount, $costAmount, $commissionIdr, $netProfit, $actor, $params
        ) {
            $vouchers = collect();

            // 1. If reseller uses stock distribution, draw from their assigned inventory first
            if ($channel === 'reseller' && $reseller && in_array($reseller->model_type, ['stock_distribution', 'hybrid'], true)) {
                $inventoryRows = ResellerInventory::query()
                    ->where('reseller_id', $reseller->id)
                    ->where('status', 'in_stock')
                    ->whereHas('voucher', fn ($q) => $q->where('voucher_profile_id', $profile->id)->where('stock_status', 'available'))
                    ->lockForUpdate()
                    ->limit($quantity)
                    ->get();

                foreach ($inventoryRows as $inv) {
                    $v = Voucher::query()->whereKey($inv->voucher_id)->lockForUpdate()->first();
                    if ($v && $v->isSellable()) {
                        $vouchers->push($v);
                        $inv->forceFill(['status' => 'sold', 'sold_at' => now()->utc()])->save();
                    }
                }
            }

            // 2. If still need vouchers, check general available stock (non-reseller-owned) or auto-generate on demand
            $needed = $quantity - $vouchers->count();
            if ($needed > 0) {
                if ($channel === 'reseller' && $reseller && $reseller->model_type === 'stock_distribution') {
                    throw new RuntimeException("Insufficient reseller inventory for {$profile->name}. Requested {$quantity}, available {$vouchers->count()}.");
                }

                $available = Voucher::query()
                    ->where('voucher_profile_id', $profile->id)
                    ->where('stock_status', 'available')
                    ->where('auth_status', 'unused')
                    ->whereNull('reseller_user_id')
                    ->when($router, fn ($q) => $q->where(fn ($w) => $w->where('router_id', $router->id)->orWhereNull('router_id')))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->limit($needed)
                    ->get();

                foreach ($available as $v) {
                    $vouchers->push($v);
                }

                $stillNeeded = $quantity - $vouchers->count();
                for ($i = 0; $i < $stillNeeded; $i++) {
                    $generated = $this->generator->createSingleVoucher(
                        profile: $profile,
                        router: $router,
                        comment: "pos-{$channel}",
                        isSimulated: $isSimulated,
                        actor: $actor,
                        stockStatus: 'reserved',
                    );
                    $vouchers->push($generated);
                }
            }

            // 3. If reseller prepaid wallet purchase, deduct atomically inside this transaction
            $chargedViaWallet = false;
            if ($channel === 'reseller' && $reseller && ($paymentMethod === 'reseller_wallet' || $reseller->model_type === 'prepaid')) {
                $payable = max(0, $grossAmount - $discountIdr);
                if ($payable > 0) {
                    $this->walletService->debit(
                        reseller: $reseller,
                        amountIdr: $payable,
                        type: 'voucher_purchase',
                        description: "Purchased {$quantity}x {$profile->name}",
                        actor: $actor,
                        idempotencyKey: $idempotencyKey ? "wallet:{$idempotencyKey}" : null,
                        isSimulated: $isSimulated,
                    );
                    $chargedViaWallet = true;
                }
            }

            // Active cashier session if applicable
            $cashierSessionId = null;
            if ($channel === 'cashier' && $actor) {
                $session = CashierSession::query()->where('user_id', $actor->id)->where('status', 'open')->latest('id')->first();
                if ($session) {
                    $cashierSessionId = $session->id;
                    if ($paymentMethod === 'cash') {
                        $session->increment('expected_cash_idr', max(0, $grossAmount - $discountIdr));
                    }
                }
            }

            $saleNumber = 'SL-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));

            $sale = VoucherSale::query()->create([
                'sale_number' => $saleNumber,
                'idempotency_key' => $idempotencyKey,
                'voucher_profile_id' => $profile->id,
                'router_id' => $router?->id,
                'channel' => $channel,
                'payment_method' => $chargedViaWallet ? 'reseller_wallet' : $paymentMethod,
                'sold_by' => $actor?->id,
                'reseller_id' => $reseller?->id,
                'cashier_session_id' => $cashierSessionId,
                'voucher_order_id' => $voucherOrderId,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'quantity' => $quantity,
                'unit_price_idr' => $unitPrice,
                'gross_amount_idr' => $grossAmount,
                'cost_amount_idr' => $costAmount,
                'gateway_fee_idr' => $gatewayFeeIdr,
                'discount_idr' => $discountIdr,
                'commission_idr' => $commissionIdr,
                'net_profit_idr' => $netProfit,
                'status' => 'completed',
                'is_simulated' => $isSimulated,
                'sold_at' => now()->utc(),
            ]);

            foreach ($vouchers as $voucher) {
                $voucher->forceFill([
                    'stock_status' => 'sold',
                    'sold_at' => now()->utc(),
                    'reseller_user_id' => $reseller?->user_id ?? $voucher->reseller_user_id,
                ])->save();

                VoucherSaleItem::query()->create([
                    'voucher_sale_id' => $sale->id,
                    'voucher_id' => $voucher->id,
                    'unit_price_idr' => $unitPrice,
                    'cost_price_idr' => (int) $profile->cost_price_idr,
                ]);

                VoucherActivityLog::query()->create([
                    'voucher_id' => $voucher->id,
                    'actor_id' => $actor?->id,
                    'event_type' => 'sold',
                    'description' => "Sold via {$channel} ({$paymentMethod}) — Sale #{$saleNumber}.",
                    'metadata' => ['sale_id' => $sale->id, 'channel' => $channel],
                    'occurred_at' => now()->utc(),
                ]);
            }

            if ($commissionIdr > 0 && $reseller) {
                $this->walletService->credit(
                    reseller: $reseller,
                    amountIdr: $commissionIdr,
                    type: 'commission',
                    description: "Commission for Sale #{$saleNumber}",
                    actor: $actor,
                    idempotencyKey: "comm:{$sale->id}",
                    referenceType: VoucherSale::class,
                    referenceId: $sale->id,
                    isSimulated: $isSimulated,
                );
            }

            return $sale;
        });

        // 4. Sync sold vouchers to MikroTik (outside DB lock so network latency never holds DB locks)
        $sale->load(['items.voucher', 'profile', 'router']);
        if ($syncNow) {
            foreach ($sale->items as $item) {
                if ($item->voucher && $item->voucher->sync_status !== 'synced') {
                    $this->syncService->syncVoucher($item->voucher, $actor);
                }
            }
        }

        $eventKey = $channel === 'reseller' ? 'reseller_sale' : 'voucher_sold';
        $this->notifications->notify($eventKey, [
            'sale_number' => $sale->sale_number,
            'package' => $profile->name,
            'qty' => $quantity,
            'total' => 'Rp'.number_format($grossAmount, 0, ',', '.'),
            'channel' => strtoupper($channel),
            'reseller' => $reseller?->business_name ?? '-',
        ]);

        $this->audit->log(
            action: 'voucher.sale_completed',
            module: 'pos',
            description: "Completed sale {$sale->sale_number}: {$quantity}x {$profile->name} via {$channel}/{$paymentMethod}.",
            target: $sale,
            actor: $actor
        );

        return $sale->fresh(['items.voucher', 'profile', 'router']);
    }

    /**
     * Refund a completed sale, revoke its unused vouchers on DB & MikroTik, and refund reseller wallet if applicable.
     */
    public function refundSale(VoucherSale $sale, string $reason, ?User $actor = null): VoucherSale
    {
        if ($sale->status !== 'completed') {
            throw new RuntimeException("Sale {$sale->sale_number} cannot be refunded (current status: {$sale->status}).");
        }

        $sale->load(['items.voucher', 'reseller']);

        DB::transaction(function () use ($sale, $reason, $actor) {
            $sale->forceFill([
                'status' => 'refunded',
                'refunded_at' => now()->utc(),
                'refund_reason' => substr($reason, 0, 255),
                'net_profit_idr' => 0,
            ])->save();

            foreach ($sale->items as $item) {
                $voucher = $item->voucher;
                if (! $voucher) {
                    continue;
                }

                $voucher->forceFill([
                    'stock_status' => 'revoked',
                    'auth_status' => 'disabled',
                ])->save();

                VoucherActivityLog::query()->create([
                    'voucher_id' => $voucher->id,
                    'actor_id' => $actor?->id,
                    'event_type' => 'refunded',
                    'description' => "Revoked due to refund of Sale #{$sale->sale_number}: {$reason}",
                    'occurred_at' => now()->utc(),
                ]);
            }

            if ($sale->reseller && $sale->payment_method === 'reseller_wallet') {
                $refundAmount = max(0, (int) $sale->gross_amount_idr - (int) $sale->discount_idr);
                if ($refundAmount > 0) {
                    $this->walletService->credit(
                        reseller: $sale->reseller,
                        amountIdr: $refundAmount,
                        type: 'refund',
                        description: "Refund for Sale #{$sale->sale_number}: {$reason}",
                        actor: $actor,
                        idempotencyKey: "refund-sale:{$sale->id}",
                        referenceType: VoucherSale::class,
                        referenceId: $sale->id,
                        isSimulated: $sale->is_simulated,
                    );
                }
            }
        });

        // Disable revoked vouchers on router
        foreach ($sale->items as $item) {
            if ($item->voucher && $item->voucher->mikrotik_user_id) {
                $this->syncService->setVoucherDisabled($item->voucher, true, $actor);
            }
        }

        $this->notifications->notify('sale_refunded', [
            'sale_number' => $sale->sale_number,
            'amount' => 'Rp'.number_format($sale->gross_amount_idr, 0, ',', '.'),
            'reason' => $reason,
        ]);

        $this->audit->log(
            action: 'voucher.sale_refunded',
            module: 'pos',
            description: "Refunded sale {$sale->sale_number}: {$reason}",
            target: $sale,
            actor: $actor
        );

        return $sale->fresh(['items.voucher']);
    }
}
