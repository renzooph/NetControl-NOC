<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VpnConnection extends Model
{
    protected $fillable = [
        'router_id',
        'name',
        'interface_name',
        'peer_role',
        'vpn_ip',
        'endpoint',
        'public_key',
        'allowed_ips',
        'status',
        'is_simulated',
        'last_handshake_at',
        'rx_bytes',
        'tx_bytes',
        'keepalive_seconds',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'last_handshake_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
