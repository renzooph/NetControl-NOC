<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LatencySample extends Model
{
    protected $fillable = [
        'router_id',
        'target_host',
        'target_label',
        'latency_ms',
        'packet_loss_percent',
        'is_reachable',
        'is_simulated',
        'sampled_at',
    ];

    protected function casts(): array
    {
        return [
            'latency_ms' => 'float',
            'packet_loss_percent' => 'float',
            'is_reachable' => 'boolean',
            'is_simulated' => 'boolean',
            'sampled_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
