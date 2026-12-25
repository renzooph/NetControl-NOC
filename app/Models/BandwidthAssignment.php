<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BandwidthAssignment extends Model
{
    protected $fillable = [
        'bandwidth_policy_id',
        'router_id',
        'client_id',
        'client_device_id',
        'target_addresses',
        'router_queue_id',
        'router_queue_name',
        'sync_status',
        'preview_config',
        'is_active',
        'applied_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'target_addresses' => 'array',
            'is_active' => 'boolean',
            'applied_at' => 'datetime',
        ];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(BandwidthPolicy::class, 'bandwidth_policy_id');
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(ClientDevice::class, 'client_device_id');
    }
}
