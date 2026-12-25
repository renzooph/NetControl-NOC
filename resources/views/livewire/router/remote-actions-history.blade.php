@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Remote Actions &amp; Change History</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Allowlisted operations only (zero arbitrary CLI). Every action tracks post-execution verification.</p>
    </div>

    <div class="noc-tabs">
        <button wire:click="$set('tab', 'actions')" class="noc-tab {{ $tab === 'actions' ? 'noc-tab-active' : 'noc-tab-inactive' }}">
            Remote Actions ({{ $actions->count() }})
        </button>
        <button wire:click="$set('tab', 'changes')" class="noc-tab {{ $tab === 'changes' ? 'noc-tab-active' : 'noc-tab-inactive' }}">
            Configuration Changes ({{ $changes->count() }})
        </button>
    </div>

    @if ($tab === 'actions')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Time (WIB)</th>
                            <th class="noc-table-th">Action</th>
                            <th class="noc-table-th">Actor</th>
                            <th class="noc-table-th">Status</th>
                            <th class="noc-table-th">Verification</th>
                            <th class="noc-table-th">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($actions as $act)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono text-[11px] text-slate-500 whitespace-nowrap">{{ Formatters::jakartaTime($act->executed_at, 'd M H:i:s') }}</td>
                                <td class="noc-table-td font-mono font-bold text-slate-900 dark:text-white">{{ $act->action_type }}</td>
                                <td class="noc-table-td">{{ $act->user?->name ?? 'System' }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$act->status" /></td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$act->verification_status" /></td>
                                <td class="noc-table-td text-[11px] max-w-md text-slate-500">{{ $act->verification_notes ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-noc.empty-state title="No remote actions executed" message="Remote router actions and post-execution verification steps will appear here." /></td></tr>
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
                            <th class="noc-table-th">Applied (WIB)</th>
                            <th class="noc-table-th">Type</th>
                            <th class="noc-table-th">Summary</th>
                            <th class="noc-table-th">Actor</th>
                            <th class="noc-table-th">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($changes as $ch)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono text-[11px] text-slate-500 whitespace-nowrap">{{ Formatters::jakartaTime($ch->applied_at, 'd M H:i:s') }}</td>
                                <td class="noc-table-td font-mono text-[11px]">{{ $ch->change_type }}</td>
                                <td class="noc-table-td font-medium text-slate-900 dark:text-white">{{ $ch->summary }}</td>
                                <td class="noc-table-td">{{ $ch->user?->name ?? 'System' }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$ch->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-noc.empty-state title="No configuration changes" message="Tracked changes to router settings, queues, and backups will appear here." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
