<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetworkEvent extends Model
{
    protected $fillable = [
        'router_id',
        'network_device_id',
        'client_id',
        'event_type',
        'severity',
        'category',
        'title',
        'description',
        'context',
        'is_simulated',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'is_simulated' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkDevice::class, 'network_device_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
