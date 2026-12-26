<?php

namespace App\Services\Finance;

use App\Models\BillingInvoice;
use App\Models\ResellerTransaction;
use App\Models\ResellerWallet;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Models\VoucherSale;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FinancialReportService
{
    /**
     * Build dashboard & profit-loss metrics, strictly separating production vs simulated data.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildProfitReport(array $filters = []): array
    {
        $includeSimulated = (bool) ($filters['include_simulated'] ?? false);

        $baseQuery = $this->applyFilters(VoucherSale::query(), $filters, $includeSimulated);

        $completed = (clone $baseQuery)->where('status', 'completed');
        $refunded = (clone $baseQuery)->where('status', 'refunded');

        $grossRevenue = (int) (clone $completed)->sum('gross_amount_idr');
        $costOfGoods = (int) (clone $completed)->sum('cost_amount_idr');
        $gatewayFees = (int) (clone $completed)->sum('gateway_fee_idr');
        $discounts = (int) (clone $completed)->sum('discount_idr');
        $commissions = (int) (clone $completed)->sum('commission_idr');
        $netProfit = (int) (clone $completed)->sum('net_profit_idr');
        $refundTotal = (int) (clone $refunded)->sum('gross_amount_idr');
        $vouchersSold = (int) (clone $completed)->sum('quantity');
        $transactionsCount = (int) (clone $completed)->count();

        $byChannel = (clone $completed)
            ->selectRaw('channel, COUNT(*) as tx_count, SUM(quantity) as qty, SUM(gross_amount_idr) as gross, SUM(net_profit_idr) as net')
            ->groupBy('channel')
            ->get()
            ->keyBy('channel')
            ->map(fn ($r) => [
                'tx_count' => (int) $r->tx_count,
                'qty' => (int) $r->qty,
                'gross_idr' => (int) $r->gross,
                'net_idr' => (int) $r->net,
            ])
            ->all();

        $receivables = (int) BillingInvoice::query()
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->selectRaw('COALESCE(SUM(total_idr - paid_amount_idr), 0) as due')
            ->value('due');

        $billingCollected = (int) BillingInvoice::query()
            ->where('status', 'paid')
            ->when(! empty($filters['from']), fn ($q) => $q->where('paid_at', '>=', Carbon::parse($filters['from'])->startOfDay()->utc()))
            ->when(! empty($filters['to']), fn ($q) => $q->where('paid_at', '<=', Carbon::parse($filters['to'])->endOfDay()->utc()))
            ->sum('paid_amount_idr');

        return [
            'is_simulated_included' => $includeSimulated,
            'gross_revenue_idr' => $grossRevenue,
            'cost_amount_idr' => $costOfGoods,
            'gateway_fee_idr' => $gatewayFees,
            'discount_idr' => $discounts,
            'commission_idr' => $commissions,
            'refund_total_idr' => $refundTotal,
            'net_profit_idr' => $netProfit,
            'billing_collected_idr' => $billingCollected,
            'receivables_idr' => $receivables,
            'vouchers_sold' => $vouchersSold,
            'transactions_count' => $transactionsCount,
            'by_channel' => $byChannel,
        ];
    }

    /**
     * Quick KPI snapshot for the Sales & Hotspot dashboards (Today, Yesterday, This Month).
     */
    public function dashboardKpis(bool $includeSimulated = false, ?int $routerId = null): array
    {
        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');
        $todayStart = now($tz)->startOfDay()->utc();
        $yesterdayStart = now($tz)->subDay()->startOfDay()->utc();
        $yesterdayEnd = now($tz)->subDay()->endOfDay()->utc();
        $monthStart = now($tz)->startOfMonth()->utc();

        $saleScope = VoucherSale::query()
            ->where('status', 'completed')
            ->when(! $includeSimulated, fn ($q) => $q->where('is_simulated', false))
            ->when($routerId, fn ($q) => $q->where('router_id', $routerId));

        $voucherScope = Voucher::query()
            ->when(! $includeSimulated, fn ($q) => $q->where('is_simulated', false))
            ->when($routerId, fn ($q) => $q->where('router_id', $routerId));

        return [
            'today_revenue_idr' => (int) (clone $saleScope)->where('sold_at', '>=', $todayStart)->sum('gross_amount_idr'),
            'yesterday_revenue_idr' => (int) (clone $saleScope)->whereBetween('sold_at', [$yesterdayStart, $yesterdayEnd])->sum('gross_amount_idr'),
            'month_revenue_idr' => (int) (clone $saleScope)->where('sold_at', '>=', $monthStart)->sum('gross_amount_idr'),
            'month_net_profit_idr' => (int) (clone $saleScope)->where('sold_at', '>=', $monthStart)->sum('net_profit_idr'),
            'vouchers_available' => (int) (clone $voucherScope)->where('stock_status', 'available')->count(),
            'vouchers_sold' => (int) (clone $voucherScope)->where('stock_status', 'sold')->count(),
            'vouchers_active' => (int) (clone $voucherScope)->where('auth_status', 'active')->count(),
            'vouchers_expired' => (int) (clone $voucherScope)->where('auth_status', 'expired')->count(),
        ];
    }

    /**
     * Reconcile App Sales vs Paid QRIS Orders vs Vouchers vs Reseller Wallet Ledgers.
     */
    public function buildReconciliationReport(): array
    {
        // 1. Paid QRIS orders that are not yet fulfilled
        $paidNotFulfilled = VoucherOrder::query()
            ->where('payment_status', 'paid')
            ->where('fulfillment_status', '!=', 'fulfilled')
            ->with('profile')
            ->get();

        // 2. Sold vouchers that failed router sync
        $soldNotSynced = Voucher::query()
            ->where('stock_status', 'sold')
            ->where('sync_status', '!=', 'synced')
            ->with(['profile', 'router'])
            ->get();

        // 3. Reseller wallet balance vs sum of immutable ledger transactions
        $walletDiscrepancies = [];
        $wallets = ResellerWallet::query()->with('reseller')->get();
        foreach ($wallets as $wallet) {
            $ledgerSum = (int) ResellerTransaction::query()
                ->where('reseller_wallet_id', $wallet->id)
                ->sum('amount_idr');
            if ($ledgerSum !== (int) $wallet->balance_idr) {
                $walletDiscrepancies[] = [
                    'reseller' => $wallet->reseller?->business_name ?? "#{$wallet->reseller_id}",
                    'wallet_balance_idr' => (int) $wallet->balance_idr,
                    'ledger_sum_idr' => $ledgerSum,
                    'delta_idr' => (int) $wallet->balance_idr - $ledgerSum,
                ];
            }
        }

        // 4. Paid fulfilled QRIS orders missing a VoucherSale record
        $fulfilledWithoutSale = VoucherOrder::query()
            ->where('payment_status', 'paid')
            ->where('fulfillment_status', 'fulfilled')
            ->whereNotIn('id', VoucherSale::query()->whereNotNull('voucher_order_id')->select('voucher_order_id'))
            ->get();

        return [
            'healthy' => $paidNotFulfilled->isEmpty()
                && $soldNotSynced->isEmpty()
                && empty($walletDiscrepancies)
                && $fulfilledWithoutSale->isEmpty(),
            'paid_not_fulfilled' => $paidNotFulfilled,
            'sold_not_synced' => $soldNotSynced,
            'wallet_discrepancies' => $walletDiscrepancies,
            'fulfilled_without_sale' => $fulfilledWithoutSale,
        ];
    }

    /**
     * Export filtered sales to CSV string.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportSalesCsv(array $filters = []): string
    {
        $includeSimulated = (bool) ($filters['include_simulated'] ?? false);
        $sales = $this->applyFilters(
            VoucherSale::query()->with(['profile', 'router', 'seller', 'reseller']),
            $filters,
            $includeSimulated
        )->orderByDesc('sold_at')->limit(5000)->get();

        $lines = [];
        $lines[] = implode(',', [
            'Sale_Number', 'Sold_At_WIB', 'Channel', 'Payment_Method', 'Package',
            'Router', 'Seller', 'Reseller', 'Qty', 'Gross_IDR', 'Cost_IDR',
            'Gateway_Fee_IDR', 'Discount_IDR', 'Commission_IDR', 'Net_Profit_IDR', 'Status', 'Simulated',
        ]);

        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');
        foreach ($sales as $s) {
            $row = [
                $s->sale_number,
                $s->sold_at?->copy()->timezone($tz)->format('Y-m-d H:i:s') ?? '',
                $s->channel,
                $s->payment_method,
                $s->profile?->name ?? '',
                $s->router?->name ?? '',
                $s->seller?->name ?? 'Self-Service',
                $s->reseller?->business_name ?? '-',
                (string) $s->quantity,
                (string) $s->gross_amount_idr,
                (string) $s->cost_amount_idr,
                (string) $s->gateway_fee_idr,
                (string) $s->discount_idr,
                (string) $s->commission_idr,
                (string) $s->net_profit_idr,
                $s->status,
                $s->is_simulated ? 'YES' : 'NO',
            ];
            $lines[] = implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $row));
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters, bool $includeSimulated): Builder
    {
        if (! $includeSimulated) {
            $query->where('is_simulated', false);
        }

        if (! empty($filters['from'])) {
            $query->where('sold_at', '>=', Carbon::parse($filters['from'], config('netcontrol.display_timezone', 'Asia/Jakarta'))->startOfDay()->utc());
        }

        if (! empty($filters['to'])) {
            $query->where('sold_at', '<=', Carbon::parse($filters['to'], config('netcontrol.display_timezone', 'Asia/Jakarta'))->endOfDay()->utc());
        }

        if (! empty($filters['profile_id'])) {
            $query->where('voucher_profile_id', (int) $filters['profile_id']);
        }

        if (! empty($filters['router_id'])) {
            $query->where('router_id', (int) $filters['router_id']);
        }

        if (! empty($filters['channel'])) {
            $query->where('channel', $filters['channel']);
        }

        if (! empty($filters['payment_method'])) {
            $query->where('payment_method', $filters['payment_method']);
        }

        if (! empty($filters['reseller_id'])) {
            $query->where('reseller_id', (int) $filters['reseller_id']);
        }

        if (! empty($filters['sold_by'])) {
            $query->where('sold_by', (int) $filters['sold_by']);
        }

        return $query;
    }
}
