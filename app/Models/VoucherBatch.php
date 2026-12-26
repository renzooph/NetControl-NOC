<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoucherBatch extends Model
{
    protected $fillable = [
        'voucher_profile_id', 'router_id', 'created_by', 'batch_code', 'name',
        'quantity', 'generated_count', 'synced_count', 'failed_count',
        'prefix', 'code_length', 'charset_type', 'password_mode',
        'comment', 'status', 'is_simulated', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'completed_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }
}
