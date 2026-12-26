<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerTransaction extends Model
{
    protected $fillable = [
        'reseller_wallet_id', 'reseller_id', 'actor_id', 'idempotency_key',
        'type', 'amount_idr', 'balance_before_idr', 'balance_after_idr',
        'reference_type', 'reference_id', 'description', 'is_simulated', 'transacted_at',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'transacted_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(ResellerWallet::class, 'reseller_wallet_id');
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
