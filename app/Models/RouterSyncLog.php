<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouterSyncLog extends Model
{
    protected $fillable = [
        'router_id', 'operation', 'entity_type', 'entity_id',
        'status', 'attempts', 'max_attempts', 'duration_ms',
        'request_summary', 'response_summary', 'error_message',
        'next_retry_at', 'completed_at', 'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'request_summary' => 'array',
            'response_summary' => 'array',
            'next_retry_at' => 'datetime',
            'completed_at' => 'datetime',
            'is_simulated' => 'boolean',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
