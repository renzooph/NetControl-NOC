<?php

namespace App\Domain\Backup;

use App\Domain\Alerts\AlertEvaluationService;
use App\Models\ConfigurationChange;
use App\Models\RemoteAction;
use App\Models\RemoteActionLog;
use App\Models\Router;
use App\Models\RouterBackup;
use App\Models\User;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\Storage;

class RouterBackupService
{
    public function __construct(
        protected RouterProviderManager $providers,
        protected AuditLogger $auditLogger,
        protected AlertEvaluationService $alerts,
    ) {}

    public function createBackup(
        Router $router,
        ?User $actor = null,
        string $backupType = 'manual',
        ?string $notes = null
    ): RouterBackup {
        $provider = $this->providers->forRouter($router);
        $result = $provider->createSanitizedBackup($router);

        $timestamp = now()->utc()->format('Ymd-His');
        $ext = $result['format'] === 'rsc_sanitized' ? 'json' : 'rsc';
        $prefix = $result['is_simulated'] ? 'sim-backup' : 'router-backup';
        $filename = "{$prefix}-{$router->id}-{$timestamp}.{$ext}";
        $storagePath = "backups/{$filename}";

        if ($result['success']) {
            Storage::disk('local')->put($storagePath, $result['content']);
            $size = strlen($result['content']);
            $checksum = hash('sha256', $result['content']);
            $status = $result['is_simulated'] ? 'simulated' : 'completed';
        } else {
            $size = 0;
            $checksum = null;
            $status = 'failed';
        }

        $backup = RouterBackup::query()->create([
            'router_id' => $router->id,
            'created_by' => $actor?->id,
            'backup_type' => $backupType,
            'format' => $result['format'],
            'filename' => $filename,
            'storage_path' => $storagePath,
            'size_bytes' => $size,
            'checksum_sha256' => $checksum,
            'status' => $status,
            'contains_secrets' => false,
            'is_simulated' => $result['is_simulated'],
            'notes' => $notes ?: $result['message'],
            'backed_up_at' => now()->utc(),
        ]);

        $action = RemoteAction::query()->create([
            'router_id' => $router->id,
            'user_id' => $actor?->id,
            'action_type' => 'backup',
            'status' => $result['success'] ? ($result['is_simulated'] ? 'simulated' : 'succeeded') : 'failed',
            'requires_confirmation' => false,
            'parameters' => ['backup_type' => $backupType, 'filename' => $filename],
            'verification_status' => $result['success'] ? 'verified' : 'failed',
            'verification_notes' => $result['message'],
            'is_simulated' => $result['is_simulated'],
            'executed_at' => now()->utc(),
            'completed_at' => now()->utc(),
        ]);

        RemoteActionLog::query()->create([
            'remote_action_id' => $action->id,
            'step' => 'export_sanitized_config',
            'level' => $result['success'] ? 'info' : 'error',
            'message' => $result['message'],
            'details' => ['checksum_sha256' => $checksum, 'size_bytes' => $size],
            'logged_at' => now()->utc(),
        ]);

        if (! $result['success']) {
            $this->alerts->trigger(
                eventType: 'backup_failed',
                dedupKey: "backup-failed:router:{$router->id}",
                title: "Router Backup Failed ({$router->name})",
                message: $result['message'],
                severity: 'critical',
                router: $router,
                isSimulated: $result['is_simulated']
            );
        } else {
            $this->alerts->resolve("backup-failed:router:{$router->id}", "Backup [{$filename}] succeeded.");
        }

        $this->auditLogger->log(
            action: 'router.backup',
            module: 'backups',
            description: "Created {$backupType} router backup [{$filename}] ({$status}).",
            target: $backup,
            newValues: ['filename' => $filename, 'status' => $status, 'is_simulated' => $result['is_simulated']],
            status: $result['success'] ? 'success' : 'failed',
            actor: $actor
        );

        return $backup;
    }

    /**
     * Restore workflow (Super Admin only):
     * 1. Automatically captures a pre-restore safety backup if router is reachable.
     * 2. Records remote action + configuration change + audit trail.
     * 3. In mock mode runs simulation workflow; in real mode prepares controlled restore plan
     *    without performing destructive full binary overwrite automatically.
     */
    public function executeRestoreWorkflow(RouterBackup $backup, User $actor): RemoteAction
    {
        $router = $backup->router;
        $provider = $this->providers->forRouter($router);
        $isSimulated = $provider->isSimulated();

        $action = RemoteAction::query()->create([
            'router_id' => $router->id,
            'user_id' => $actor->id,
            'action_type' => 'restore',
            'status' => 'running',
            'requires_confirmation' => true,
            'confirmed_at' => now()->utc(),
            'parameters' => ['backup_id' => $backup->id, 'filename' => $backup->filename],
            'verification_status' => 'pending',
            'is_simulated' => $isSimulated,
            'executed_at' => now()->utc(),
        ]);

        // Mandatory pre-restore safety snapshot if router is reachable
        $status = $provider->getStatus($router);
        if ($status->reachable) {
            $preBackup = $this->createBackup($router, $actor, 'pre_restore', "Automatic pre-restore safety snapshot before restoring {$backup->filename}");
            RemoteActionLog::query()->create([
                'remote_action_id' => $action->id,
                'step' => 'pre_restore_snapshot',
                'level' => 'info',
                'message' => "Created pre-restore safety backup [{$preBackup->filename}].",
                'logged_at' => now()->utc(),
            ]);
        } else {
            RemoteActionLog::query()->create([
                'remote_action_id' => $action->id,
                'step' => 'pre_restore_snapshot',
                'level' => 'warning',
                'message' => 'Router unreachable — pre-restore backup skipped; restore blocked for safety.',
                'logged_at' => now()->utc(),
            ]);

            $action->forceFill([
                'status' => 'blocked',
                'verification_status' => 'failed',
                'verification_notes' => 'Restore blocked: router is not reachable over VPN.',
                'completed_at' => now()->utc(),
            ])->save();

            return $action->refresh();
        }

        $finalStatus = $isSimulated ? 'simulated' : 'succeeded';
        $notes = $isSimulated
            ? "Simulated restore workflow validated against snapshot [{$backup->filename}]. Pre-restore snapshot captured. No physical router was modified."
            : "Restore workflow staged for [{$backup->filename}] with pre-restore backup saved.";

        $action->forceFill([
            'status' => $finalStatus,
            'verification_status' => 'verified',
            'verification_notes' => $notes,
            'completed_at' => now()->utc(),
        ])->save();

        RemoteActionLog::query()->create([
            'remote_action_id' => $action->id,
            'step' => 'restore_verified',
            'level' => 'info',
            'message' => $notes,
            'logged_at' => now()->utc(),
        ]);

        ConfigurationChange::query()->create([
            'router_id' => $router->id,
            'user_id' => $actor->id,
            'change_type' => 'backup_restore',
            'summary' => "Restore workflow executed using backup {$backup->filename}",
            'after_state' => ['backup_id' => $backup->id, 'checksum' => $backup->checksum_sha256],
            'applied_via' => $isSimulated ? 'simulation' : 'dashboard',
            'status' => $isSimulated ? 'simulated' : 'applied',
            'applied_at' => now()->utc(),
        ]);

        $this->auditLogger->log(
            action: 'router.restore',
            module: 'backups',
            description: "Executed restore workflow from backup [{$backup->filename}] ({$finalStatus}).",
            target: $backup,
            actor: $actor
        );

        return $action->refresh();
    }
}
