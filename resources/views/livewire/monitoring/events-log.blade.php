@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Network Events Timeline</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Chronological connectivity, VPN, router, client, bandwidth, and backup events.</p>
        </div>
        <div class="flex items-center gap-2.5">
            <select wire:model.live="category" class="noc-input w-44">
                <option value="all">All Categories</option>
                <option value="connectivity">Connectivity</option>
                <option value="router">Router</option>
                <option value="vpn">VPN</option>
                <option value="client">Client</option>
                <option value="bandwidth">Bandwidth</option>
                <option value="backup">Backup</option>
            </select>
            <select wire:model.live="severity" class="noc-input w-40">
                <option value="all">All Severities</option>
                <option value="info">Info</option>
                <option value="warning">Warning</option>
                <option value="critical">Critical</option>
            </select>
        </div>
    </div>

    <div class="noc-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Time (WIB)</th>
                        <th class="noc-table-th">Category</th>
                        <th class="noc-table-th">Severity</th>
                        <th class="noc-table-th">Event</th>
                        <th class="noc-table-th">Source</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $ev)
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                            <td class="noc-table-td num-mono text-[11px] text-slate-500 whitespace-nowrap">{{ Formatters::jakartaTime($ev->occurred_at, 'd M Y H:i:s') }}</td>
                            <td class="noc-table-td"><span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.06] font-mono uppercase text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $ev->category }}</span></td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$ev->severity" /></td>
                            <td class="noc-table-td">
                                <div class="font-bold text-slate-900 dark:text-white">{{ $ev->title }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $ev->description }}</div>
                            </td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$ev->is_simulated ? 'simulated' : 'connected'" :label="$ev->is_simulated ? 'SIMULATED' : 'REAL'" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-noc.empty-state title="No matching events" message="Try widening your category or severity filter." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
