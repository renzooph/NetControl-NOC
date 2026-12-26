<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherImport extends Model
{
    protected $fillable = [
        'router_id', 'uploaded_by', 'filename', 'source_format',
        'total_rows', 'imported_rows', 'duplicate_rows', 'failed_rows', 'error_report', 'status',
    ];

    protected function casts(): array
    {
        return [
            'error_report' => 'array',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
