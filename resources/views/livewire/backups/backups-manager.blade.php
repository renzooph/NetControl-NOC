@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Router Configuration Backups</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Sanitized exports stored privately with SHA-256 integrity hashes (no plaintext credentials). Daily schedule: 03:00 UTC.</p>
        </div>
    </div>

    @can('backups.create')
        <div class="noc-card p-4 flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[220px]">
                <label class="block text-xs font-medium mb-1">Manual Backup Notes (optional)</label>
                <input type="text" wire:model="backupNotes" class="noc-input" placeholder="e.g., Pre-maintenance sanitized export">
            </div>
            <button wire:click="createManualBackup" wire:loading.attr="disabled" class="noc-btn-primary">
                <i data-lucide="archive" class="w-3.5 h-3.5"></i> Create Sanitized Backup
            </button>
        </div>
    @endcan

    <div class="noc-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="noc-table-th">Snapshot File</th>
                    <th class="noc-table-th">Type / Format</th>
                    <th class="noc-table-th">Size / SHA-256</th>
                    <th class="noc-table-th">Status</th>
                    <th class="noc-table-th">Backed Up (WIB)</th>
                    <th class="noc-table-th text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($backups as $b)
                    <tr>
                        <td class="noc-table-td">
                            <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $b->filename }}</div>
                            <div class="text-[11px] text-slate-500">{{ $b->notes }}</div>
                        </td>
                        <td class="noc-table-td font-mono text-[11px]">
                            <span class="uppercase">{{ $b->backup_type }}</span>
                            <div class="text-slate-400">{{ $b->format }} · secrets: {{ $b->contains_secrets ? 'yes' : 'sanitized' }}</div>
                        </td>
                        <td class="noc-table-td font-mono text-[11px]">
                            {{ Formatters::bytes($b->size_bytes) }}
                            <div class="text-[10px] text-slate-400">{{ substr((string) $b->checksum_sha256, 0, 16) }}…</div>
                        </td>
                        <td class="noc-table-td"><x-noc.status-badge :status="$b->status" /></td>
                        <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($b->backed_up_at, 'd M Y H:i') }}</td>
                        <td class="noc-table-td text-right space-x-2 whitespace-nowrap">
                            @if (\Illuminate\Support\Facades\Storage::disk('local')->exists($b->storage_path))
                                <a href="{{ route('backups.download', $b) }}" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">Download</a>
                            @endif
                            @can('backups.restore')
                                <button wire:click="promptRestore({{ $b->id }})" class="text-[11px] text-amber-600 dark:text-amber-400 hover:underline cursor-pointer">Restore</button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-noc.empty-state title="No backups yet" message="Create a manual backup or wait for the scheduled daily snapshot." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Super Admin Restore Confirmation Dialog --}}
    @if ($restoreTarget)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4">
            <div class="noc-card w-full max-w-md p-6 space-y-4 border-amber-500/40">
                <h3 class="text-sm font-bold text-amber-600 dark:text-amber-400">Super Admin Restore Confirmation</h3>
                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    You are initiating the restore workflow for <code class="font-mono font-semibold">{{ $restoreTarget->filename }}</code>.
                    NetControl NOC will automatically capture a <strong>pre-restore safety snapshot</strong> before proceeding if the router is reachable.
                </p>
                <div class="flex justify-end gap-2">
                    <button wire:click="$set('confirmRestoreBackupId', null)" class="noc-btn-secondary">Cancel</button>
                    <button wire:click="confirmRestore" class="noc-btn-danger">Confirm Restore Workflow</button>
                </div>
            </div>
        </div>
    @endif
</div>
