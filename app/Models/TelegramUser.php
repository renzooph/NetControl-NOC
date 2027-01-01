<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramUser extends Model
{
    protected $fillable = [
        'telegram_chat_id',
        'telegram_username',
        'full_name',
        'role',
        'family_member_id',
        'phone_wa',
        'state',
        'state_payload',
        'notifications_enabled',
        'last_interaction_at',
    ];

    protected function casts(): array
    {
        return [
            'state_payload' => 'array',
            'notifications_enabled' => 'boolean',
            'last_interaction_at' => 'datetime',
        ];
    }

    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class);
    }

    public function setState(?string $state, array $payload = []): void
    {
        $this->forceFill([
            'state' => $state,
            'state_payload' => $state === null ? null : $payload,
        ])->save();
    }

    public function clearState(): void
    {
        $this->setState(null, []);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
