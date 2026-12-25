<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemoteActionLog extends Model
{
    protected $fillable = [
        'remote_action_id',
        'step',
        'level',
        'message',
        'details',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'logged_at' => 'datetime',
        ];
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(RemoteAction::class, 'remote_action_id');
    }
}
