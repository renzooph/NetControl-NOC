@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Network Infrastructure & Client Devices</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Honest monitoring capability reporting — devices without SNMP/API are explicitly labeled Limited or Unsupported.</p>
        </div>
        @can('monitoring.poll')
            <button wire:click="runHealthCheck" class="noc-btn-primary">
                <i data-lucide="activity" class="w-3.5 h-3.5"></i> Run Device Health Check
            </button>
        @endcan
    </div>

    <div class="flex gap-2 border-b border-slate-200 dark:border-slate-800">
        <button wire:click="$set('tab', 'infrastructure')" class="px-3.5 py-2 text-xs font-semibold border-b-2 transition cursor-pointer {{ $tab === 'infrastructure' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
            Infrastructure Hardware ({{ $infraDevices->count() }})
        </button>
        <button wire:click="$set('tab', 'clients')" class="px-3.5 py-2 text-xs font-semibold border-b-2 transition cursor-pointer {{ $tab === 'clients' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
            All LAN Client Devices ({{ $clientDevices->count() }})
        </button>
    </div>

    @if ($tab === 'infrastructure')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($infraDevices as $dev)
                <div class="noc-card p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $dev->name }}</h3>
                                <x-noc.status-badge :status="$dev->status" />
                            </div>
                            <div class="text-[11px] font-mono text-slate-500 mt-0.5">
                                {{ $dev->vendor }} {{ $dev->model }} · IP: {{ $dev->ip_address ?? 'N/A (Unmanaged L2)' }}
                            </div>
                        </div>
                        <x-noc.status-badge :status="$dev->monitoring_capability === 'full' ? 'connected' : ($dev->monitoring_capability === 'limited' ? 'limited' : 'unknown')" :label="strtoupper($dev->monitoring_capability).' MONITORING'" />
                    </div>

                    <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-xs font-mono">
                        <div>
                            <div class="text-[10px] text-slate-400">METHOD</div>
                            <div>{{ strtoupper($dev->monitoring_method) }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-400">LATENCY</div>
                            <div>{{ $dev->latency_ms !== null ? number_format($dev->latency_ms, 2).' ms' : 'Unsupported' }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-400">PACKET LOSS</div>
                            <div>{{ $dev->packet_loss_percent !== null ? number_format($dev->packet_loss_percent, 1).'%' : 'Unsupported' }}</div>
                        </div>
                    </div>

                    @if (! empty($dev->metadata['limitations']))
                        <div class="rounded bg-slate-50 dark:bg-slate-800/70 px-3 py-2 text-[11px] text-slate-600 dark:text-slate-400">
                            {{ $dev->metadata['limitations'] }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="noc-card p-3 flex flex-wrap items-center gap-3">
            <input type="text" wire:model.live.debounce.250ms="search" placeholder="Filter by name, IP, MAC, or hostname..." class="noc-input flex-1 min-w-[200px]">
            <select wire:model.live="filterPresence" class="noc-input w-40">
                <option value="all">All Devices</option>
                <option value="online">Online Only</option>
                <option value="offline">Offline Only</option>
                <option value="unknown">Unknown Only</option>
            </select>
        </div>

        <div class="noc-card overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Device / Owner</th>
                        <th class="noc-table-th">IP & MAC</th>
                        <th class="noc-table-th">Status</th>
                        <th class="noc-table-th">Live Rate</th>
                        <th class="noc-table-th">Volume</th>
                        <th class="noc-table-th text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clientDevices as $d)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="noc-table-td">
                                <div class="font-semibold text-slate-900 dark:text-white flex items-center gap-1.5">
                                    {{ $d->name }}
                                    @if (! $d->is_known)
                                        <x-noc.status-badge status="warning" label="UNKNOWN" />
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500">{{ $d->client?->name ?? 'Unassigned' }} · {{ ucfirst($d->device_type) }} ({{ strtoupper($d->connection_type) }})</div>
                            </td>
                            <td class="noc-table-td font-mono">
                                <div>{{ $d->ip_address ?? '—' }}</div>
                                <div class="text-[10px] text-slate-400">{{ $d->mac_address }}</div>
                            </td>
                            <td class="noc-table-td">
                                <x-noc.status-badge :status="$d->is_online ? 'online' : 'offline'" />
                                <div class="text-[10px] font-mono text-slate-400 mt-0.5">{{ $d->online_source }}</div>
                            </td>
                            <td class="noc-table-td font-mono">
                                <div class="text-sky-600 dark:text-sky-400">&darr; {{ Formatters::rate($d->download_bps) }}</div>
                                <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($d->upload_bps) }}</div>
                            </td>
                            <td class="noc-table-td font-mono">
                                <div>{{ Formatters::bytes($d->total_download_bytes) }}</div>
                                <div class="text-slate-400">{{ Formatters::bytes($d->total_upload_bytes) }}</div>
                            </td>
                            <td class="noc-table-td text-right">
                                @if (! $d->is_known || ! $d->client_id)
                                    @can('clients.manage')
                                        <button wire:click="openQuickAssign({{ $d->id }})" class="noc-btn-secondary py-1 px-2 text-[11px]">Identify</button>
                                    @endcan
                                @else
                                    <span class="text-[11px] text-slate-400">Known</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-noc.empty-state title="No devices match" message="Try adjusting your search or filter criteria." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($assigningDeviceId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4">
            <div class="noc-card w-full max-w-md p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Identify & Assign Unknown Device</h3>
                <form wire:submit="saveQuickAssign" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Device Friendly Name</label>
                        <input type="text" wire:model="assignDeviceName" class="noc-input" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Assign to Client</label>
                        <select wire:model="assignClientId" class="noc-input" required>
                            <option value="">Select client...</option>
                            @foreach ($clients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('assigningDeviceId', null)" class="noc-btn-secondary">Cancel</button>
                        <button type="submit" class="noc-btn-primary">Confirm Assignment</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
