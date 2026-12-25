@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Security Audit Trail &amp; Login History</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Immutable record of administrative actions, permission denials, and sign-in attempts with automatic secret redaction.</p>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="noc-tabs">
            <button wire:click="$set('tab', 'audit')" class="noc-tab {{ $tab === 'audit' ? 'noc-tab-active' : 'noc-tab-inactive' }}">
                Audit Logs ({{ $auditLogs->count() }})
            </button>
            <button wire:click="$set('tab', 'logins')" class="noc-tab {{ $tab === 'logins' ? 'noc-tab-active' : 'noc-tab-inactive' }}">
                Login History ({{ $loginLogs->count() }})
            </button>
        </div>

        @if ($tab === 'audit')
            <select wire:model.live="moduleFilter" class="noc-input w-44">
                <option value="all">All Modules</option>
                <option value="auth">Auth</option>
                <option value="security">Security</option>
                <option value="clients">Clients</option>
                <option value="bandwidth">Bandwidth</option>
                <option value="router">Router</option>
                <option value="backups">Backups</option>
                <option value="alerts">Alerts</option>
                <option value="system">System</option>
            </select>
        @endif
    </div>

    @if ($tab === 'audit')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Time (WIB)</th>
                            <th class="noc-table-th">Actor</th>
                            <th class="noc-table-th">Module / Action</th>
                            <th class="noc-table-th">Description</th>
                            <th class="noc-table-th">IP</th>
                            <th class="noc-table-th">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($auditLogs as $log)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono text-[11px] text-slate-500 whitespace-nowrap">{{ Formatters::jakartaTime($log->occurred_at, 'd M H:i:s') }}</td>
                                <td class="noc-table-td font-medium">{{ $log->user?->email ?? 'System' }}</td>
                                <td class="noc-table-td font-mono text-[11px]"><span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.06]">{{ $log->module }}</span> · {{ $log->action }}</td>
                                <td class="noc-table-td max-w-md">{{ $log->description }}</td>
                                <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ $log->ip_address ?? 'cli' }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$log->status === 'success' ? 'connected' : $log->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-noc.empty-state title="No audit logs yet" message="Administrative actions will be logged automatically." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Time (WIB)</th>
                            <th class="noc-table-th">Email</th>
                            <th class="noc-table-th">IP Address</th>
                            <th class="noc-table-th">Status</th>
                            <th class="noc-table-th">Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($loginLogs as $l)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono text-[11px] text-slate-500 whitespace-nowrap">{{ Formatters::jakartaTime($l->logged_at, 'd M H:i:s') }}</td>
                                <td class="noc-table-td font-mono font-semibold text-slate-900 dark:text-white">{{ $l->email }}</td>
                                <td class="noc-table-td num-mono text-slate-500">{{ $l->ip_address }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$l->status === 'success' ? 'connected' : ($l->status === 'logout' ? 'info' : 'failed')" :label="strtoupper($l->status)" /></td>
                                <td class="noc-table-td text-[11px] text-slate-500">{{ $l->failure_reason ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-noc.empty-state title="No login records" message="Authentication attempts will appear here." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
