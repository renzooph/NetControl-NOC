@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div>
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Remote Actions &amp; Configuration Change History</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Allowlisted remote operations only (no arbitrary CLI). Every operation tracks post-execution verification.</p>
    </div>

    <div class="flex gap-2 border-b border-slate-200 dark:border-slate-800">
        <button wire:click="$set('tab', 'actions')" class="px-3.5 py-2 text-xs font-semibold border-b-2 cursor-pointer {{ $tab === 'actions' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
            Remote Actions ({{ $actions->count() }})
        </button>
        <button wire:click="$set('tab', 'changes')" class="px-3.5 py-2 text-xs font-semibold border-b-2 cursor-pointer {{ $tab === 'changes' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
            Configuration Changes ({{ $changes->count() }})
        </button>
    </div>

    @if ($tab === 'actions')
        <div class="noc-card overflow-x-auto">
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
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($act->executed_at, 'd M H:i:s') }}</td>
                            <td class="noc-table-td font-mono font-semibold">{{ $act->action_type }}</td>
                            <td class="noc-table-td">{{ $act->user?->name ?? 'System' }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$act->status" /></td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$act->verification_status" /></td>
                            <td class="noc-table-td text-[11px] max-w-md">{{ $act->verification_notes ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-noc.empty-state title="No remote actions executed" message="Remote router actions and their post-execution verifications will appear here." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="noc-card overflow-x-auto">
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
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($ch->applied_at, 'd M H:i:s') }}</td>
                            <td class="noc-table-td font-mono">{{ $ch->change_type }}</td>
                            <td class="noc-table-td">{{ $ch->summary }}</td>
                            <td class="noc-table-td">{{ $ch->user?->name ?? 'System' }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$ch->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-noc.empty-state title="No configuration changes yet" message="Tracked changes to router settings, queues, and backups will be logged here." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
