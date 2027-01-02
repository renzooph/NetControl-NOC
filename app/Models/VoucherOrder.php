<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoucherOrder extends Model
{
    protected $fillable = [
        'order_code', 'lookup_token_hash', 'idempotency_key',
        'voucher_profile_id', 'router_id', 'payment_gateway_id', 'gateway_provider',
        'quantity', 'customer_whatsapp', 'amount_idr', 'gateway_fee_idr', 'total_paid_idr', 'net_amount_idr', 'currency',
        'payment_status', 'fulfillment_status', 'fulfillment_attempts', 'fulfillment_error',
        'qris_payload', 'qris_image_url', 'payment_link', 'gateway_reference',
        'expires_at', 'paid_at', 'fulfilled_at', 'is_simulated',
    ];

    protected $hidden = [
        'lookup_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'is_simulated' => 'boolean',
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

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(VoucherOrderItem::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function isExpired(): bool
    {
        return $this->payment_status === 'expired' || ($this->payment_status === 'pending' && $this->expires_at->isPast());
    }

    public function effectiveTotalPayableIdr(): int
    {
        return (int) ($this->total_paid_idr ?: $this->amount_idr);
    }

    public function buyerFeeIdr(): int
    {
        return max(0, $this->effectiveTotalPayableIdr() - (int) $this->amount_idr);
    }

    public function providerKey(): string
    {
        return (string) ($this->gateway_provider ?: $this->gateway?->provider ?: '');
    }
}
