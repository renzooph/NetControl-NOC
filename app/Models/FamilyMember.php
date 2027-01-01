<?php

namespace App\Models;

use App\Support\Formatters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class FamilyMember extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'router_id', 'family_package_id', 'family_name', 'phone_wa', 'address_note',
        'connection_mode', 'access_code', 'password_encrypted', 'pin_hash',
        'max_devices', 'mac_cookie_enabled', 'custom_download_mbps', 'custom_upload_mbps',
        'monthly_price_idr', 'billing_day', 'next_due_date', 'grace_period_days',
        'isolation_mode', 'status', 'mikrotik_user_id',
        'last_synced_at', 'last_reminder_at', 'isolated_at', 'notes', 'is_simulated',
    ];

    protected $hidden = [
        'password_encrypted',
        'pin_hash',
    ];

    protected function casts(): array
    {
        return [
            'mac_cookie_enabled' => 'boolean',
            'custom_download_mbps' => 'float',
            'custom_upload_mbps' => 'float',
            'next_due_date' => 'date',
            'last_synced_at' => 'datetime',
            'last_reminder_at' => 'datetime',
            'isolated_at' => 'datetime',
            'is_simulated' => 'boolean',
        ];
    }

    public function setPlainPassword(string $plain): void
    {
        $this->password_encrypted = Crypt::encryptString($plain);
    }

    public function getPlainPassword(): string
    {
        return Crypt::decryptString($this->password_encrypted);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(FamilyPackage::class, 'family_package_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(FamilyInvoice::class);
    }

    public function effectiveDownloadMbps(): float
    {
        return (float) ($this->custom_download_mbps ?? $this->package?->download_mbps ?? 15.0);
    }

    public function effectiveUploadMbps(): float
    {
        return (float) ($this->custom_upload_mbps ?? $this->package?->upload_mbps ?? 10.0);
    }

    public function effectiveProfileName(): string
    {
        if ($this->status === 'isolated' && $this->isolation_mode === 'soft_throttle') {
            return 'trinet-isolir';
        }

        if ($this->custom_download_mbps || $this->custom_upload_mbps) {
            return 'trinet-custom-'.strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $this->access_code));
        }

        return $this->package?->mikrotik_profile_name ?? 'trinet-home-lite';
    }

    public function speedLabel(): string
    {
        return Formatters::mbpsNumber($this->effectiveDownloadMbps()).' Mbps / '.Formatters::mbpsNumber($this->effectiveUploadMbps()).' Mbps';
    }

    public function daysUntilDue(): int
    {
        if (! $this->next_due_date) {
            return 0;
        }

        return (int) now('Asia/Jakarta')->startOfDay()->diffInDays($this->next_due_date->copy()->startOfDay(), false);
    }

    public function directAccessToken(): string
    {
        return substr(hash_hmac('sha256', 'trinet-member:'.$this->id.':'.strtoupper($this->access_code), (string) config('app.key')), 0, 16);
    }

    public function verifyDirectToken(string $token): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }

        return hash_equals($this->directAccessToken(), $token);
    }

    public function directPortalUrl(): string
    {
        return rtrim((string) config('app.url', 'https://trinet.web.id'), '/')
            .'/m/'.rawurlencode($this->access_code).'/'.$this->directAccessToken();
    }

    public function telegramDeepLink(string $botUsername): string
    {
        $username = ltrim(trim($botUsername), '@');

        return "https://t.me/{$username}?start=m_{$this->access_code}_{$this->directAccessToken()}";
    }
}
