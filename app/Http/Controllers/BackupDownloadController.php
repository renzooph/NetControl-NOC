<?php

namespace App\Http\Controllers;

use App\Models\RouterBackup;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupDownloadController extends Controller
{
    public function __invoke(RouterBackup $backup, AuditLogger $audit): StreamedResponse
    {
        if (! Storage::disk('local')->exists($backup->storage_path)) {
            abort(404, 'Backup file not found in private storage.');
        }

        $audit->log('router.backup_downloaded', 'backups', "Downloaded sanitized backup [{$backup->filename}].", $backup);

        return Storage::disk('local')->download($backup->storage_path, $backup->filename);
    }
}
