<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemoteAction extends Model
{
    protected $fillable = [
        'router_id',
        'user_id',
        'action_type',
        'status',
        'requires_confirmation',
        'confirmed_at',
        'parameters',
        'preview_payload',
        'verification_status',
        'verification_notes',
        'is_simulated',
        'executed_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requires_confirmation' => 'boolean',
            'confirmed_at' => 'datetime',
            'parameters' => 'array',
            'is_simulated' => 'boolean',
            'executed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(RemoteActionLog::class);
    }
}
