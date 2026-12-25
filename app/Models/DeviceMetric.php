<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceMetric extends Model
{
    protected $fillable = [
        'network_device_id',
        'status',
        'latency_ms',
        'packet_loss_percent',
        'cpu_percent',
        'memory_percent',
        'is_simulated',
        'sampled_at',
    ];

    protected function casts(): array
    {
        return [
            'latency_ms' => 'float',
            'packet_loss_percent' => 'float',
            'cpu_percent' => 'float',
            'memory_percent' => 'float',
            'is_simulated' => 'boolean',
            'sampled_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkDevice::class, 'network_device_id');
    }
}
