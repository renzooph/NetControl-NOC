<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalledGardenEntry extends Model
{
    protected $fillable = [
        'router_id', 'domain', 'category', 'action', 'mikrotik_id',
        'sync_status', 'last_verified_at', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'last_verified_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
