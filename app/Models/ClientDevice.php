<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientDevice extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'client_id',
        'router_id',
        'name',
        'hostname',
        'mac_address',
        'ip_address',
        'device_type',
        'connection_type',
        'is_known',
        'is_online',
        'online_source',
        'last_seen_at',
        'last_traffic_at',
        'download_bps',
        'upload_bps',
        'total_download_bytes',
        'total_upload_bytes',
        'is_simulated',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_known' => 'boolean',
            'is_online' => 'boolean',
            'is_simulated' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_traffic_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function connections(): HasMany
    {
        return $this->hasMany(DeviceConnection::class);
    }

    public function bandwidthAssignments(): HasMany
    {
        return $this->hasMany(BandwidthAssignment::class);
    }
}
