<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class NetworkDevice extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'router_id',
        'name',
        'device_type',
        'vendor',
        'model',
        'ip_address',
        'mac_address',
        'monitoring_method',
        'monitoring_capability',
        'status',
        'is_simulated',
        'latency_ms',
        'packet_loss_percent',
        'last_seen_at',
        'last_checked_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'latency_ms' => 'float',
            'packet_loss_percent' => 'float',
            'last_seen_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(DeviceMetric::class);
    }
}
