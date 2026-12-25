<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'email',
        'phone',
        'notes',
        'status',
        'priority',
        'suspended_at',
        'suspended_reason',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'is_simulated' => 'boolean',
        ];
    }

    public function devices(): HasMany
    {
        return $this->hasMany(ClientDevice::class);
    }

    public function bandwidthAssignments(): HasMany
    {
        return $this->hasMany(BandwidthAssignment::class);
    }

    public function bandwidthSamples(): HasMany
    {
        return $this->hasMany(BandwidthSample::class);
    }

    public function usageSummaries(): HasMany
    {
        return $this->hasMany(UsageSummary::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }
}
