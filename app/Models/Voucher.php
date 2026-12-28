<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class Voucher extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'voucher_profile_id', 'voucher_batch_id', 'router_id', 'reseller_user_id',
        'username', 'password_encrypted', 'mikrotik_user_id',
        'stock_status', 'sync_status', 'auth_status',
        'price_idr', 'reseller_price_idr', 'cost_price_idr',
        'expiration_type', 'uptime_limit_seconds', 'validity_seconds', 'quota_limit_bytes',
        'mac_binding', 'bound_mac_address', 'first_login_at', 'expires_at',
        'uptime_used_seconds', 'bytes_in', 'bytes_out', 'sold_at', 'comment', 'is_simulated',
        'is_custom_manual', 'shared_users', 'custom_download_mbps', 'custom_upload_mbps',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'mac_binding' => 'boolean',
            'is_simulated' => 'boolean',
            'is_custom_manual' => 'boolean',
            'custom_download_mbps' => 'float',
            'custom_upload_mbps' => 'float',
            'first_login_at' => 'datetime',
            'expires_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }

    public function setPlainPassword(string $plain): void
    {
        $this->password_encrypted = Crypt::encryptString($plain);
    }

    public function getPlainPassword(): string
    {
        return Crypt::decryptString($this->password_encrypted);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(VoucherProfile::class, 'voucher_profile_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(VoucherBatch::class, 'voucher_batch_id');
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function resellerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_user_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(VoucherActivityLog::class);
    }

    public function isExpiredNow(): bool
    {
        if ($this->auth_status === 'expired') {
            return true;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return true;
        }

        if ($this->uptime_limit_seconds && $this->uptime_used_seconds >= $this->uptime_limit_seconds) {
            return true;
        }

        if ($this->quota_limit_bytes && ($this->bytes_in + $this->bytes_out) >= $this->quota_limit_bytes) {
            return true;
        }

        return false;
    }

    public function isSellable(): bool
    {
        return $this->stock_status === 'available'
            && ! in_array($this->auth_status, ['expired', 'disabled'], true);
    }
}
