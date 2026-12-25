<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BandwidthPolicy extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'scope',
        'policy_type',
        'download_limit_kbps',
        'upload_limit_kbps',
        'min_download_kbps',
        'min_upload_kbps',
        'burst_download_kbps',
        'burst_upload_kbps',
        'priority',
        'queue_strategy',
        'schedule_enabled',
        'schedule_days',
        'schedule_start_time',
        'schedule_end_time',
        'boost_expires_at',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'schedule_enabled' => 'boolean',
            'schedule_days' => 'array',
            'boost_expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(BandwidthAssignment::class);
    }

    public function downloadLimitMbps(): float
    {
        return round($this->download_limit_kbps / 1000, 2);
    }

    public function uploadLimitMbps(): float
    {
        return round($this->upload_limit_kbps / 1000, 2);
    }
}
