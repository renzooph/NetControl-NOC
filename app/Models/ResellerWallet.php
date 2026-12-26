<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResellerWallet extends Model
{
    protected $fillable = [
        'reseller_id', 'balance_idr', 'total_deposited_idr', 'total_spent_idr', 'total_commission_idr',
    ];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ResellerTransaction::class);
    }
}
