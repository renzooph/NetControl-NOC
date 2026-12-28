<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VoucherProfile extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'router_id', 'name', 'code', 'description',
        'price_idr', 'reseller_price_idr', 'cost_price_idr',
        'rate_limit_download_kbps', 'rate_limit_upload_kbps',
        'burst_download_kbps', 'burst_upload_kbps',
        'uptime_limit_seconds', 'validity_seconds', 'quota_limit_bytes',
        'shared_users', 'mac_binding', 'expiration_type',
        'mikrotik_profile_name', 'mikrotik_profile_id',
        'address_pool', 'session_timeout', 'keepalive_timeout', 'mac_cookie_timeout',
        'is_active', 'is_public_qris', 'color_hex', 'is_archived', 'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'mac_binding' => 'boolean',
            'is_active' => 'boolean',
            'is_public_qris' => 'boolean',
            'is_archived' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(VoucherBatch::class);
    }

    public function routerOsRateLimit(): string
    {
        $ul = $this->formatKbps($this->rate_limit_upload_kbps);
        $dl = $this->formatKbps($this->rate_limit_download_kbps);

        if ($this->burst_download_kbps && $this->burst_upload_kbps) {
            $bUl = $this->formatKbps($this->burst_upload_kbps);
            $bDl = $this->formatKbps($this->burst_download_kbps);
            $tUl = $this->formatKbps((int) round($this->rate_limit_upload_kbps * 0.75));
            $tDl = $this->formatKbps((int) round($this->rate_limit_download_kbps * 0.75));

            return "{$ul}/{$dl} {$bUl}/{$bDl} {$tUl}/{$tDl} 10/10";
        }

        return "{$ul}/{$dl}";
    }

    public function speedLabel(): string
    {
        return 'Up to '.\App\Support\Formatters::kbpsToMbpsLabel($this->rate_limit_download_kbps);
    }

    public function speedPairLabel(): string
    {
        return \App\Support\Formatters::kbpsToMbpsLabel($this->rate_limit_download_kbps)
            .' / '.\App\Support\Formatters::kbpsToMbpsLabel($this->rate_limit_upload_kbps);
    }

    protected function formatKbps(int $kbps): string
    {
        if ($kbps >= 1000 && $kbps % 1000 === 0) {
            return ($kbps / 1000).'M';
        }

        return $kbps.'k';
    }
}
