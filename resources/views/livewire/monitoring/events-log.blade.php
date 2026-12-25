@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Network Events Timeline</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Chronological connectivity, VPN, router, client, bandwidth, and backup events.</p>
        </div>
        <div class="flex items-center gap-2">
            <select wire:model.live="category" class="noc-input w-40">
                <option value="all">All Categories</option>
                <option value="connectivity">Connectivity</option>
                <option value="router">Router</option>
                <option value="vpn">VPN</option>
                <option value="client">Client</option>
                <option value="bandwidth">Bandwidth</option>
                <option value="backup">Backup</option>
            </select>
            <select wire:model.live="severity" class="noc-input w-36">
                <option value="all">All Severities</option>
                <option value="info">Info</option>
                <option value="warning">Warning</option>
                <option value="critical">Critical</option>
            </select>
        </div>
    </div>

    <div class="noc-card overflow-x-auto">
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
                    <tr>
                        <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($ev->occurred_at, 'd M Y H:i:s') }}</td>
                        <td class="noc-table-td font-mono uppercase text-[11px]">{{ $ev->category }}</td>
                        <td class="noc-table-td"><x-noc.status-badge :status="$ev->severity" /></td>
                        <td class="noc-table-td">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $ev->title }}</div>
                            <div class="text-[11px] text-slate-500">{{ $ev->description }}</div>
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
