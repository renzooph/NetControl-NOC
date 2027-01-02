<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyInvoice extends Model
{
    protected $fillable = [
        'invoice_number', 'family_member_id', 'billing_period',
        'amount_idr', 'fee_idr', 'total_paid_idr', 'net_amount_idr', 'due_date', 'status',
        'payment_method', 'payment_gateway', 'gateway_reference',
        'payment_url', 'payment_link', 'qris_payload', 'qris_image_url', 'payment_expires_at',
        'paid_at', 'recorded_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'payment_expires_at' => 'datetime',
        ];
    }

    public function effectiveTotalPayableIdr(): int
    {
        return (int) ($this->total_paid_idr ?: $this->amount_idr);
    }

    public function buyerFeeIdr(): int
    {
        return max(0, $this->effectiveTotalPayableIdr() - (int) $this->amount_idr);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
