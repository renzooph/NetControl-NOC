<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RouterBackup extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'router_id',
        'created_by',
        'backup_type',
        'format',
        'filename',
        'storage_path',
        'size_bytes',
        'checksum_sha256',
        'status',
        'contains_secrets',
        'is_simulated',
        'notes',
        'backed_up_at',
    ];

    protected function casts(): array
    {
        return [
            'contains_secrets' => 'boolean',
            'is_simulated' => 'boolean',
            'backed_up_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
