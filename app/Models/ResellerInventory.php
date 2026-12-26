<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerInventory extends Model
{
    protected $table = 'reseller_inventory';

    protected $fillable = [
        'reseller_id', 'voucher_id', 'assigned_by', 'assigned_price_idr', 'status', 'assigned_at', 'sold_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
