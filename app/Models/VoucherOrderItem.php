<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherOrderItem extends Model
{
    protected $fillable = [
        'voucher_order_id', 'voucher_id', 'voucher_profile_id', 'unit_price_idr',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(VoucherOrder::class, 'voucher_order_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(VoucherProfile::class, 'voucher_profile_id');
    }
}
