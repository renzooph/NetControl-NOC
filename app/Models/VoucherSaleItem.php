<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherSaleItem extends Model
{
    protected $fillable = [
        'voucher_sale_id', 'voucher_id', 'unit_price_idr', 'cost_price_idr',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(VoucherSale::class, 'voucher_sale_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
