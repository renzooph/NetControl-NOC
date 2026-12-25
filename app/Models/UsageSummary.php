<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageSummary extends Model
{
    protected $fillable = [
        'router_id',
        'client_id',
        'client_device_id',
        'period_date',
        'total_download_bytes',
        'total_upload_bytes',
        'avg_download_bps',
        'peak_download_bps',
        'accounting_source',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'period_date' => 'date',
            'is_simulated' => 'boolean',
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
