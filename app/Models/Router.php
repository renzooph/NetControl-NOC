<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class Router extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'model',
        'identity',
        'driver',
        'host',
        'vpn_ip',
        'lan_ip',
        'rest_port',
        'use_https',
        'verify_ssl',
        'timeout_seconds',
        'monitor_username',
        'monitor_password_encrypted',
        'control_username',
        'control_password_encrypted',
        'wan_interface',
        'lan_interface',
        'wg_interface',
        'hotspot_dns_name',
        'wifi_ssid',
        'tls_ca_cert_path',
        'status',
        'is_simulated',
        'is_primary',
        'consecutive_failures',
        'circuit_open_until',
        'last_seen_at',
        'last_successful_sync_at',
        'last_failure_at',
        'last_error',
        'ros_version',
        'board_name',
        'architecture',
        'uptime_seconds',
        'metadata',
    ];

    protected $hidden = [
        'monitor_password_encrypted',
        'control_password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'use_https' => 'boolean',
            'verify_ssl' => 'boolean',
            'is_simulated' => 'boolean',
            'is_primary' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_successful_sync_at' => 'datetime',
            'circuit_open_until' => 'datetime',
            'last_failure_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function setMonitorPassword(?string $plain): void
    {
        $this->monitor_password_encrypted = ($plain !== null && $plain !== '')
            ? Crypt::encryptString($plain)
            : null;
    }

    public function getMonitorPassword(): ?string
    {
        if (! $this->monitor_password_encrypted) {
            return null;
        }

        return Crypt::decryptString($this->monitor_password_encrypted);
    }

    public function setControlPassword(?string $plain): void
    {
        $this->control_password_encrypted = ($plain !== null && $plain !== '')
            ? Crypt::encryptString($plain)
            : null;
    }

    public function getControlPassword(): ?string
    {
        if (! $this->control_password_encrypted) {
            return null;
        }

        return Crypt::decryptString($this->control_password_encrypted);
    }

    public function isMockMode(): bool
    {
        return $this->driver === 'mock' || $this->is_simulated;
    }

    public function interfaces(): HasMany
    {
        return $this->hasMany(NetworkInterface::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(RouterMetric::class);
    }

    public function trafficSamples(): HasMany
    {
        return $this->hasMany(TrafficSample::class);
    }

    public function vpnConnections(): HasMany
    {
        return $this->hasMany(VpnConnection::class);
    }

    public function ipLeases(): HasMany
    {
        return $this->hasMany(IpLease::class);
    }

    public function backups(): HasMany
    {
        return $this->hasMany(RouterBackup::class);
    }

    public function remoteActions(): HasMany
    {
        return $this->hasMany(RemoteAction::class);
    }
}
