<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class CustomerSubscription extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_id', 'service_plan_id', 'router_id', 'service_type',
        'username', 'password_encrypted', 'ip_address', 'mac_address',
        'address', 'installation_date', 'due_day', 'next_due_date',
        'status', 'isolated_at', 'technician_notes', 'mikrotik_secret_id',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'installation_date' => 'date',
            'next_due_date' => 'date',
            'isolated_at' => 'datetime',
        ];
    }

    public function setPlainPassword(?string $plain): void
    {
        $this->password_encrypted = ($plain !== null && $plain !== '')
            ? Crypt::encryptString($plain)
            : null;
    }

    public function getPlainPassword(): ?string
    {
        return $this->password_encrypted ? Crypt::decryptString($this->password_encrypted) : null;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class, 'service_plan_id');
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(BillingInvoice::class);
    }

    public function planHistories(): HasMany
    {
        return $this->hasMany(BillingPlanHistory::class);
    }
}
