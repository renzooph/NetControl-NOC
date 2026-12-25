<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouterMetric extends Model
{
    protected $fillable = [
        'router_id',
        'cpu_load_percent',
        'memory_used_bytes',
        'memory_total_bytes',
        'memory_used_percent',
        'uptime_seconds',
        'temperature_c',
        'active_connections',
        'online_clients_count',
        'offline_clients_count',
        'is_simulated',
        'sampled_at',
    ];

    protected function casts(): array
    {
        return [
            'cpu_load_percent' => 'float',
            'memory_used_percent' => 'float',
            'temperature_c' => 'float',
            'is_simulated' => 'boolean',
            'sampled_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
