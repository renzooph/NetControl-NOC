<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    protected $fillable = [
        'voucher_order_id', 'payment_gateway_id', 'gateway_provider', 'external_id',
        'amount_idr', 'currency', 'status', 'request_payload', 'response_payload',
        'verified_at', 'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'verified_at' => 'datetime',
            'is_simulated' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(VoucherOrder::class, 'voucher_order_id');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }
}
