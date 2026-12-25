@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div>
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Security Audit Trail &amp; Login History</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Immutable record of administrative actions, permission denials, and authentication attempts (secrets automatically redacted).</p>
    </div>

    <div class="flex items-center justify-between flex-wrap gap-2 border-b border-slate-200 dark:border-slate-800">
        <div class="flex gap-2">
            <button wire:click="$set('tab', 'audit')" class="px-3.5 py-2 text-xs font-semibold border-b-2 cursor-pointer {{ $tab === 'audit' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
                Audit Logs ({{ $auditLogs->count() }})
            </button>
            <button wire:click="$set('tab', 'logins')" class="px-3.5 py-2 text-xs font-semibold border-b-2 cursor-pointer {{ $tab === 'logins' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
                Login History ({{ $loginLogs->count() }})
            </button>
        </div>
        @if ($tab === 'audit')
            <select wire:model.live="moduleFilter" class="noc-input w-40 mb-1.5">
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
        <div class="noc-card overflow-x-auto">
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
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($log->occurred_at, 'd M H:i:s') }}</td>
                            <td class="noc-table-td">{{ $log->user?->email ?? 'System' }}</td>
                            <td class="noc-table-td font-mono text-[11px]">{{ $log->module }} · {{ $log->action }}</td>
                            <td class="noc-table-td max-w-md">{{ $log->description }}</td>
                            <td class="noc-table-td font-mono text-[11px]">{{ $log->ip_address ?? 'cli' }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$log->status === 'success' ? 'connected' : $log->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-noc.empty-state title="No audit logs yet" message="Administrative actions will be logged automatically." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="noc-card overflow-x-auto">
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
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($l->logged_at, 'd M H:i:s') }}</td>
                            <td class="noc-table-td font-mono">{{ $l->email }}</td>
                            <td class="noc-table-td font-mono">{{ $l->ip_address }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$l->status === 'success' ? 'connected' : ($l->status === 'logout' ? 'info' : 'failed')" :label="strtoupper($l->status)" /></td>
                            <td class="noc-table-td text-[11px]">{{ $l->failure_reason ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-noc.empty-state title="No login records" message="Authentication attempts will appear here." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
