<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Reseller extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'business_name', 'phone', 'address',
        'model_type', 'commission_percent', 'credit_limit_idr',
        'low_balance_threshold_idr', 'is_active', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(ResellerWallet::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ResellerTransaction::class);
    }

    public function inventory(): HasMany
    {
        return $this->hasMany(ResellerInventory::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(VoucherSale::class);
    }
}
