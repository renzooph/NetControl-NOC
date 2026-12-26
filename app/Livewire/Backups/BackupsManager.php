<?php

namespace App\Livewire\Backups;

use App\Domain\Backup\RouterBackupService;
use App\Models\RouterBackup;
use App\Services\RouterOS\RouterProviderManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Router Backups & Configuration')]
class BackupsManager extends Component
{
    public string $backupNotes = '';

    public ?int $confirmRestoreBackupId = null;

    public ?int $previewBackupId = null;

    public ?string $previewContent = null;

    public function inspectBackup(int $backupId): void
    {
        abort_unless(auth()->user()?->hasPermission('backups.view'), 403);
        $backup = RouterBackup::query()->findOrFail($backupId);
        $this->previewBackupId = $backup->id;
        $this->previewContent = \Illuminate\Support\Facades\Storage::disk('local')->exists($backup->storage_path)
            ? \Illuminate\Support\Facades\Storage::disk('local')->get($backup->storage_path)
            : 'Snapshot file is not stored on local disk (metadata record only).';
    }

    public function createManualBackup(RouterProviderManager $providers, RouterBackupService $backupService): void
    {
        abort_unless(auth()->user()?->hasPermission('backups.create'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $backup = $backupService->createBackup($router, auth()->user(), 'manual', $this->backupNotes ?: null);
        $this->backupNotes = '';

        $this->dispatch('noc-toast', message: "Backup [{$backup->filename}] created ({$backup->status}).", type: $backup->status === 'failed' ? 'error' : 'success');
    }

    public function promptRestore(int $backupId): void
    {
        abort_unless(auth()->user()?->hasPermission('backups.restore'), 403);
        $this->confirmRestoreBackupId = $backupId;
    }

    public function confirmRestore(RouterBackupService $backupService): void
    {
        abort_unless(auth()->user()?->hasPermission('backups.restore'), 403);
        $backup = RouterBackup::query()->with('router')->findOrFail($this->confirmRestoreBackupId);
        $action = $backupService->executeRestoreWorkflow($backup, auth()->user());
        $this->confirmRestoreBackupId = null;

        $this->dispatch('noc-toast', message: $action->verification_notes ?: "Restore workflow finished ({$action->status}).", type: $action->status === 'blocked' ? 'error' : 'warning');
    }

    public function render(RouterProviderManager $providers)
    {
        return view('livewire.backups.backups-manager', [
            'router' => $providers->primaryRouter(),
            'backups' => RouterBackup::query()->with(['creator', 'router'])->latest('backed_up_at')->get(),
            'restoreTarget' => $this->confirmRestoreBackupId ? RouterBackup::query()->find($this->confirmRestoreBackupId) : null,
            'previewBackup' => $this->previewBackupId ? RouterBackup::query()->find($this->previewBackupId) : null,
        ]);
    }
}
