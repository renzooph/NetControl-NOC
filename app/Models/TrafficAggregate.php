<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrafficAggregate extends Model
{
    protected $fillable = [
        'router_id',
        'period_type',
        'period_start',
        'period_end',
        'total_download_bytes',
        'total_upload_bytes',
        'avg_download_bps',
        'avg_upload_bps',
        'peak_download_bps',
        'peak_upload_bps',
        'avg_latency_ms',
        'avg_packet_loss_percent',
        'accounting_source',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'avg_latency_ms' => 'float',
            'avg_packet_loss_percent' => 'float',
            'is_simulated' => 'boolean',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
