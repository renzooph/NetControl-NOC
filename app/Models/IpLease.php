<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpLease extends Model
{
    protected $fillable = [
        'router_id',
        'client_device_id',
        'mac_address',
        'ip_address',
        'hostname',
        'server_name',
        'status',
        'is_dynamic',
        'expires_after',
        'last_seen_at',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'is_dynamic' => 'boolean',
            'is_simulated' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function clientDevice(): BelongsTo
    {
        return $this->belongsTo(ClientDevice::class);
    }
}
