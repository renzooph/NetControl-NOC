<?php

namespace App\Models;

use App\Support\Formatters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FamilyPackage extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'router_id', 'name', 'slug', 'description',
        'download_mbps', 'upload_mbps', 'burst_download_mbps', 'burst_upload_mbps',
        'recommended_devices', 'default_max_devices', 'monthly_price_idr',
        'mikrotik_profile_name', 'is_popular', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'download_mbps' => 'float',
            'upload_mbps' => 'float',
            'burst_download_mbps' => 'float',
            'burst_upload_mbps' => 'float',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(FamilyMember::class);
    }

    public function speedLabel(): string
    {
        return 'Up to '.Formatters::mbpsNumber($this->download_mbps).' Mbps';
    }

    public function routerOsRateLimit(): string
    {
        $ul = max(1, (int) round($this->upload_mbps)).'M';
        $dl = max(1, (int) round($this->download_mbps)).'M';

        if ($this->burst_download_mbps && $this->burst_upload_mbps) {
            $bUl = max(1, (int) round($this->burst_upload_mbps)).'M';
            $bDl = max(1, (int) round($this->burst_download_mbps)).'M';
            $tUl = max(1, (int) round($this->upload_mbps * 0.8)).'M';
            $tDl = max(1, (int) round($this->download_mbps * 0.8)).'M';

            return "{$ul}/{$dl} {$bUl}/{$bDl} {$tUl}/{$tDl} 10/10 5";
        }

        return "{$ul}/{$dl}";
    }
}
