<?php

namespace App\Services\Reseller;

use App\Models\Reseller;
use App\Models\ResellerInventory;
use App\Models\ResellerTransaction;
use App\Models\ResellerWallet;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherActivityLog;
use App\Services\Notification\NotificationCenterService;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ResellerWalletService
{
    public function __construct(
        protected AuditLogger $audit,
        protected NotificationCenterService $notifications,
    ) {}

    public function ensureWallet(Reseller $reseller): ResellerWallet
    {
        return ResellerWallet::query()->firstOrCreate(
            ['reseller_id' => $reseller->id],
            [
                'balance_idr' => 0,
                'total_deposited_idr' => 0,
                'total_spent_idr' => 0,
                'total_commission_idr' => 0,
            ]
        );
    }

    /**
     * Credit reseller wallet (deposit, topup, refund, commission, positive adjustment).
     */
    public function credit(
        Reseller $reseller,
        int $amountIdr,
        string $type,
        string $description,
        ?User $actor = null,
        ?string $idempotencyKey = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        bool $isSimulated = false
    ): ResellerTransaction {
        if ($amountIdr <= 0) {
            throw new InvalidArgumentException('Credit amount must be a positive integer in Rupiah.');
        }

        if (! in_array($type, ['deposit', 'topup', 'refund', 'commission', 'adjustment'], true)) {
            throw new InvalidArgumentException("Invalid credit transaction type: {$type}");
        }

        $this->ensureWallet($reseller);

        $tx = DB::transaction(function () use (
            $reseller, $amountIdr, $type, $description, $actor, $idempotencyKey, $referenceType, $referenceId, $isSimulated
        ) {
            if ($idempotencyKey) {
                $existing = ResellerTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            /** @var ResellerWallet $wallet */
            $wallet = ResellerWallet::query()
                ->where('reseller_id', $reseller->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = (int) $wallet->balance_idr;
            $after = $before + $amountIdr;

            $updates = ['balance_idr' => $after];
            if (in_array($type, ['deposit', 'topup'], true)) {
                $updates['total_deposited_idr'] = (int) $wallet->total_deposited_idr + $amountIdr;
            } elseif ($type === 'commission') {
                $updates['total_commission_idr'] = (int) $wallet->total_commission_idr + $amountIdr;
            }

            $wallet->forceFill($updates)->save();

            return ResellerTransaction::query()->create([
                'reseller_wallet_id' => $wallet->id,
                'reseller_id' => $reseller->id,
                'actor_id' => $actor?->id,
                'idempotency_key' => $idempotencyKey,
                'type' => $type,
                'amount_idr' => $amountIdr,
                'balance_before_idr' => $before,
                'balance_after_idr' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
                'is_simulated' => $isSimulated,
                'transacted_at' => now()->utc(),
            ]);
        });

        if (in_array($type, ['deposit', 'topup'], true)) {
            $this->notifications->notify('reseller_deposit', [
                'reseller' => $reseller->business_name,
                'amount' => 'Rp'.number_format($amountIdr, 0, ',', '.'),
                'balance' => 'Rp'.number_format($tx->balance_after_idr, 0, ',', '.'),
            ]);
        }

        $this->audit->log(
            action: "reseller.wallet_{$type}",
            module: 'reseller',
            description: "Credited Rp{$amountIdr} ({$type}) to {$reseller->business_name}. Balance: {$tx->balance_after_idr}",
            target: $tx,
            actor: $actor
        );

        return $tx;
    }

    /**
     * Atomically debit reseller wallet with row-level lock, preventing negative balance and double spending.
     */
    public function debit(
        Reseller $reseller,
        int $amountIdr,
        string $type,
        string $description,
        ?User $actor = null,
        ?string $idempotencyKey = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        bool $isSimulated = false
    ): ResellerTransaction {
        if ($amountIdr <= 0) {
            throw new InvalidArgumentException('Debit amount must be a positive integer in Rupiah.');
        }

        if (! in_array($type, ['voucher_purchase', 'withdrawal', 'adjustment'], true)) {
            throw new InvalidArgumentException("Invalid debit transaction type: {$type}");
        }

        $this->ensureWallet($reseller);

        $tx = DB::transaction(function () use (
            $reseller, $amountIdr, $type, $description, $actor, $idempotencyKey, $referenceType, $referenceId, $isSimulated
        ) {
            if ($idempotencyKey) {
                $existing = ResellerTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            /** @var ResellerWallet $wallet */
            $wallet = ResellerWallet::query()
                ->where('reseller_id', $reseller->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = (int) $wallet->balance_idr;
            $minAllowed = -1 * (int) $reseller->credit_limit_idr;
            $after = $before - $amountIdr;

            if ($after < $minAllowed) {
                throw new RuntimeException(
                    "Insufficient reseller wallet balance. Available: Rp".number_format($before, 0, ',', '.')
                    .", Required: Rp".number_format($amountIdr, 0, ',', '.').'.'
                );
            }

            $updates = ['balance_idr' => $after];
            if ($type === 'voucher_purchase') {
                $updates['total_spent_idr'] = (int) $wallet->total_spent_idr + $amountIdr;
            }

            $wallet->forceFill($updates)->save();

            return ResellerTransaction::query()->create([
                'reseller_wallet_id' => $wallet->id,
                'reseller_id' => $reseller->id,
                'actor_id' => $actor?->id,
                'idempotency_key' => $idempotencyKey,
                'type' => $type,
                'amount_idr' => -$amountIdr,
                'balance_before_idr' => $before,
                'balance_after_idr' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
                'is_simulated' => $isSimulated,
                'transacted_at' => now()->utc(),
            ]);
        });

        if ($tx->balance_after_idr <= (int) $reseller->low_balance_threshold_idr) {
            $this->notifications->notify('reseller_low_balance', [
                'reseller' => $reseller->business_name,
                'balance' => 'Rp'.number_format($tx->balance_after_idr, 0, ',', '.'),
            ]);
        }

        return $tx;
    }

    /**
     * Distribute existing available vouchers into a reseller's inventory (STOCK DISTRIBUTION model).
     *
     * @param  array<int, int>  $voucherIds
     * @return array{assigned: int, skipped: int}
     */
    public function distributeStock(Reseller $reseller, array $voucherIds, ?User $actor = null): array
    {
        return DB::transaction(function () use ($reseller, $voucherIds, $actor) {
            $vouchers = Voucher::query()
                ->whereIn('id', $voucherIds)
                ->where('stock_status', 'available')
                ->whereNull('reseller_user_id')
                ->lockForUpdate()
                ->get();

            $assigned = 0;
            foreach ($vouchers as $voucher) {
                $voucher->forceFill([
                    'reseller_user_id' => $reseller->user_id,
                ])->save();

                ResellerInventory::query()->create([
                    'reseller_id' => $reseller->id,
                    'voucher_id' => $voucher->id,
                    'assigned_by' => $actor?->id,
                    'assigned_price_idr' => $voucher->reseller_price_idr,
                    'status' => 'in_stock',
                    'assigned_at' => now()->utc(),
                ]);

                VoucherActivityLog::query()->create([
                    'voucher_id' => $voucher->id,
                    'actor_id' => $actor?->id,
                    'event_type' => 'distributed_to_reseller',
                    'description' => "Assigned voucher {$voucher->username} to reseller {$reseller->business_name}.",
                    'occurred_at' => now()->utc(),
                ]);

                $assigned++;
            }

            $this->audit->log(
                action: 'reseller.stock_distributed',
                module: 'reseller',
                description: "Distributed {$assigned} vouchers to reseller {$reseller->business_name}.",
                target: $reseller,
                actor: $actor
            );

            return [
                'assigned' => $assigned,
                'skipped' => count($voucherIds) - $assigned,
            ];
        });
    }
}
