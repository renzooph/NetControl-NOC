<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class NotificationChannel extends Model
{
    protected $fillable = [
        'name',
        'type',
        'config_encrypted',
        'is_enabled',
        'min_severity',
        'notify_on_recovery',
        'last_tested_at',
        'last_test_status',
    ];

    protected $hidden = [
        'config_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'notify_on_recovery' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    public function setConfig(array $config): void
    {
        $this->config_encrypted = Crypt::encryptString(json_encode($config));
    }

    public function getConfig(): array
    {
        if (! $this->config_encrypted) {
            return [];
        }

        return json_decode(Crypt::decryptString($this->config_encrypted), true) ?? [];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }
}
