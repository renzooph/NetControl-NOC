<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetworkInterface extends Model
{
    protected $fillable = [
        'router_id',
        'name',
        'type',
        'role',
        'mac_address',
        'ip_address',
        'status',
        'running',
        'link_speed',
        'rx_bps',
        'tx_bps',
        'rx_bytes_total',
        'tx_bytes_total',
        'rx_packets',
        'tx_packets',
        'rx_errors',
        'tx_errors',
        'is_simulated',
        'last_polled_at',
    ];

    protected function casts(): array
    {
        return [
            'running' => 'boolean',
            'is_simulated' => 'boolean',
            'last_polled_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
