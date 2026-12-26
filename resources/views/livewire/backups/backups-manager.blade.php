@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Router Configuration Backups</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sanitized exports stored privately with SHA-256 integrity hashes (zero plaintext secrets). Daily automated schedule: 03:00 UTC.</p>
    </div>

    @can('backups.create')
        <div class="noc-card p-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
            <div class="flex-1">
                <input type="text" wire:model="backupNotes" class="noc-input" placeholder="Manual snapshot notes (optional, e.g. Pre-maintenance export)...">
            </div>
            <button wire:click="createManualBackup" wire:loading.attr="disabled" class="noc-btn-primary shrink-0">
                <i data-lucide="archive" class="w-3.5 h-3.5"></i>
                <span>Create Sanitized Backup</span>
            </button>
        </div>
    @endcan

    <div class="noc-card overflow-hidden">
        <div class="overflow-x-auto">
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
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                            <td class="noc-table-td">
                                <div class="font-mono font-bold text-slate-900 dark:text-white">{{ $b->filename }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $b->notes }}</div>
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">
                                <span class="px-2 py-0.5 rounded-md bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 uppercase text-[10px] font-semibold">{{ $b->backup_type }}</span>
                                <div class="text-slate-400 mt-1">{{ $b->format }} · {{ $b->contains_secrets ? 'secrets' : 'sanitized' }}</div>
                            </td>
                            <td class="noc-table-td num-mono text-[11px]">
                                <div class="font-semibold">{{ Formatters::bytes($b->size_bytes) }}</div>
                                <div class="text-[10px] text-slate-400">{{ substr((string) $b->checksum_sha256, 0, 16) }}&hellip;</div>
                            </td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$b->status" /></td>
                            <td class="noc-table-td num-mono text-[11px] text-slate-500 whitespace-nowrap">{{ Formatters::jakartaTime($b->backed_up_at, 'd M Y H:i') }}</td>
                            <td class="noc-table-td text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button wire:click="inspectBackup({{ $b->id }})" title="Preview Snapshot" class="noc-icon-btn">
                                        <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                    </button>
                                    @if (\Illuminate\Support\Facades\Storage::disk('local')->exists($b->storage_path))
                                        <a href="{{ route('backups.download', $b) }}" title="Download Sanitized Backup" class="noc-icon-btn">
                                            <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                        </a>
                                    @endif
                                    @can('backups.restore')
                                        <button wire:click="promptRestore({{ $b->id }})" title="Restore Snapshot (Super Admin)" class="noc-icon-btn text-amber-600 dark:text-amber-400">
                                            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-noc.empty-state title="No backups yet" message="Create a manual backup or wait for the scheduled daily snapshot." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Super Admin Restore Confirmation Dialog --}}
    @if ($restoreTarget)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-4 border-amber-500/40">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <i data-lucide="rotate-ccw" class="w-5 h-5"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Super Admin Restore Confirmation</h3>
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    You are initiating the restore workflow for <code class="font-mono font-semibold text-indigo-600 dark:text-indigo-400">{{ $restoreTarget->filename }}</code>.
                    NetControl NOC will automatically capture a <strong>pre-restore safety snapshot</strong> before proceeding if the router is reachable.
                </p>
                <div class="flex justify-end gap-2 pt-2">
                    <button wire:click="$set('confirmRestoreBackupId', null)" class="noc-btn-secondary">Cancel</button>
                    <button wire:click="confirmRestore" class="noc-btn-danger">Confirm Restore</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Snapshot Content Preview Modal --}}
    @if ($previewBackup)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-3xl p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $previewBackup->filename }}</h3>
                        <p class="text-[11px] num-mono text-slate-500 mt-0.5">
                            {{ Formatters::bytes($previewBackup->size_bytes) }} · {{ Formatters::jakartaTime($previewBackup->backed_up_at) }} · SHA-256: {{ substr((string) $previewBackup->checksum_sha256, 0, 24) }}&hellip;
                        </p>
                    </div>
                    <button wire:click="$set('previewBackupId', null)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <pre class="p-4 rounded-xl bg-[#0B101B] text-emerald-300 border border-white/[0.08] font-mono text-[11px] overflow-auto max-h-96">{{ $previewContent }}</pre>
                <div class="flex justify-end gap-2">
                    @if (\Illuminate\Support\Facades\Storage::disk('local')->exists($previewBackup->storage_path))
                        <a href="{{ route('backups.download', $previewBackup) }}" class="noc-btn-primary">Download File</a>
                    @endif
                    <button wire:click="$set('previewBackupId', null)" class="noc-btn-secondary">Close</button>
                </div>
            </div>
        </div>
    @endif
</div>
