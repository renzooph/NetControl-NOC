<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'direction',
        'telegram_chat_id',
        'event_type',
        'command_or_action',
        'payload_summary',
        'status',
        'error_message',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_summary' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
