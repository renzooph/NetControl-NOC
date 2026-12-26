<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoucherSale extends Model
{
    protected $fillable = [
        'sale_number', 'idempotency_key', 'voucher_profile_id', 'router_id',
        'channel', 'payment_method', 'sold_by', 'reseller_id', 'cashier_session_id',
        'voucher_order_id', 'customer_name', 'customer_phone', 'quantity',
        'unit_price_idr', 'gross_amount_idr', 'cost_amount_idr', 'gateway_fee_idr',
        'discount_idr', 'commission_idr', 'net_profit_idr', 'status',
        'refunded_at', 'refund_reason', 'is_simulated', 'sold_at',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'refunded_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(VoucherProfile::class, 'voucher_profile_id');
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VoucherSaleItem::class);
    }
}
