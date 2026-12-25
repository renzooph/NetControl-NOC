<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BandwidthSample extends Model
{
    protected $fillable = [
        'router_id',
        'client_id',
        'client_device_id',
        'accounting_source',
        'download_bps',
        'upload_bps',
        'download_bytes_delta',
        'upload_bytes_delta',
        'is_simulated',
        'sampled_at',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'sampled_at' => 'datetime',
        ];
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
