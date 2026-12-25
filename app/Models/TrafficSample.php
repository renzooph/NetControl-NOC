<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrafficSample extends Model
{
    protected $fillable = [
        'router_id',
        'network_interface_id',
        'interface_name',
        'download_bps',
        'upload_bps',
        'rx_bytes_delta',
        'tx_bytes_delta',
        'utilization_percent',
        'is_simulated',
        'sampled_at',
    ];

    protected function casts(): array
    {
        return [
            'utilization_percent' => 'float',
            'is_simulated' => 'boolean',
            'sampled_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function networkInterface(): BelongsTo
    {
        return $this->belongsTo(NetworkInterface::class);
    }
}
