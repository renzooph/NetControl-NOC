<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class PaymentGateway extends Model
{
    protected $fillable = [
        'provider', 'display_name', 'environment', 'merchant_id',
        'credentials_encrypted', 'callback_url', 'min_amount_idr', 'max_amount_idr',
        'fee_flat_idr', 'fee_percent', 'is_active', 'is_default', 'is_configured', 'config_notes',
    ];

    protected $hidden = [
        'credentials_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'fee_percent' => 'float',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'is_configured' => 'boolean',
        ];
    }

    public function setCredentials(array $creds): void
    {
        $this->credentials_encrypted = Crypt::encryptString(json_encode($creds));
    }

    public function getCredentials(): array
    {
        if (! $this->credentials_encrypted) {
            return [];
        }

        return json_decode(Crypt::decryptString($this->credentials_encrypted), true) ?? [];
    }

    public function calculateFee(int $amountIdr): int
    {
        return (int) $this->fee_flat_idr + (int) round($amountIdr * ($this->fee_percent / 100));
    }

    public function orders(): HasMany
    {
        return $this->hasMany(VoucherOrder::class);
    }
}
