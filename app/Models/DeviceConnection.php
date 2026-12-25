<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceConnection extends Model
{
    protected $fillable = [
        'client_device_id',
        'ip_address',
        'connection_type',
        'connected_at',
        'disconnected_at',
        'duration_seconds',
        'rx_bytes',
        'tx_bytes',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'disconnected_at' => 'datetime',
            'is_simulated' => 'boolean',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(ClientDevice::class, 'client_device_id');
    }
}
