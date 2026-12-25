<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'event_type',
        'metric',
        'operator',
        'threshold_value',
        'severity',
        'cooldown_minutes',
        'failure_threshold',
        'notify_on_recovery',
        'is_enabled',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'threshold_value' => 'float',
            'notify_on_recovery' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }
}
