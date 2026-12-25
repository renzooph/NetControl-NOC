@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Network &amp; Client Devices</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Transparent hardware monitoring capabilities — unmanaged devices without SNMP or API are explicitly marked Limited or Unsupported.</p>
        </div>
        @can('monitoring.poll')
            <button wire:click="runHealthCheck" class="noc-btn-primary">
                <i data-lucide="activity" class="w-3.5 h-3.5"></i>
                <span>Run Health Check</span>
            </button>
        @endcan
    </div>

    <div class="noc-tabs">
        <button wire:click="$set('tab', 'infrastructure')" class="noc-tab {{ $tab === 'infrastructure' ? 'noc-tab-active' : 'noc-tab-inactive' }}">
            Infrastructure Hardware ({{ $infraDevices->count() }})
        </button>
        <button wire:click="$set('tab', 'clients')" class="noc-tab {{ $tab === 'clients' ? 'noc-tab-active' : 'noc-tab-inactive' }}">
            All LAN Devices ({{ $clientDevices->count() }})
        </button>
    </div>

    @if ($tab === 'infrastructure')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($infraDevices as $dev)
                @php
                    $iconMap = ['ont' => 'globe', 'router' => 'router', 'ap' => 'wifi', 'switch' => 'server'];
                    $tintMap = ['ont' => 'bg-sky-500/12 text-sky-600 dark:text-sky-400', 'router' => 'bg-indigo-500/12 text-indigo-600 dark:text-indigo-400', 'ap' => 'bg-amber-500/12 text-amber-600 dark:text-amber-400', 'switch' => 'bg-slate-500/12 text-slate-500'];
                @endphp
                <div class="noc-card p-5 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3.5 min-w-0">
                            <div class="h-11 w-11 rounded-2xl flex items-center justify-center shrink-0 {{ $tintMap[$dev->device_type] ?? 'bg-indigo-500/10 text-indigo-500' }}">
                                <i data-lucide="{{ $iconMap[$dev->device_type] ?? 'hard-drive' }}" class="w-5 h-5"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $dev->name }}</h3>
                                    <x-noc.status-badge :status="$dev->status" :pulse="true" />
                                </div>
                                <div class="text-[11px] num-mono text-slate-500 mt-1">
                                    {{ $dev->vendor }} {{ $dev->model }} · {{ $dev->ip_address ?? 'Unmanaged L2 (No IP)' }}
                                </div>
                            </div>
                        </div>
                        <x-noc.status-badge :status="$dev->monitoring_capability === 'full' ? 'connected' : ($dev->monitoring_capability === 'limited' ? 'limited' : 'unknown')" :label="strtoupper($dev->monitoring_capability)" />
                    </div>

                    <div class="grid grid-cols-3 gap-3 num-mono">
                        <div class="noc-card-subtle px-3 py-2.5">
                            <div class="text-[10px] text-slate-400">METHOD</div>
                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100 mt-0.5">{{ strtoupper($dev->monitoring_method) }}</div>
                        </div>
                        <div class="noc-card-subtle px-3 py-2.5">
                            <div class="text-[10px] text-slate-400">LATENCY</div>
                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100 mt-0.5">{{ $dev->latency_ms !== null ? number_format($dev->latency_ms, 2).' ms' : 'Unsupported' }}</div>
                        </div>
                        <div class="noc-card-subtle px-3 py-2.5">
                            <div class="text-[10px] text-slate-400">PACKET LOSS</div>
                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100 mt-0.5">{{ $dev->packet_loss_percent !== null ? number_format($dev->packet_loss_percent, 1).'%' : 'Unsupported' }}</div>
                        </div>
                    </div>

                    @if (! empty($dev->metadata['limitations']))
                        <div class="rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/60 dark:border-white/[0.05] px-3.5 py-2.5 text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                            {{ $dev->metadata['limitations'] }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="noc-card p-3 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
            <div class="relative flex-1">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text" wire:model.live.debounce.250ms="search" placeholder="Filter by device name, IP, MAC, or hostname..." class="noc-input pl-10">
            </div>
            <select wire:model.live="filterPresence" class="noc-input sm:w-44">
                <option value="all">All Devices</option>
                <option value="online">Online Only</option>
                <option value="offline">Offline Only</option>
                <option value="unknown">Unknown Only</option>
            </select>
        </div>

        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Device / Owner</th>
                            <th class="noc-table-th">IP &amp; MAC</th>
                            <th class="noc-table-th">Status</th>
                            <th class="noc-table-th">Live Rate</th>
                            <th class="noc-table-th">Volume</th>
                            <th class="noc-table-th text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($clientDevices as $d)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td">
                                    <div class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                        <span>{{ $d->name }}</span>
                                        @if (! $d->is_known)
                                            <x-noc.status-badge status="warning" label="UNKNOWN" />
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $d->client?->name ?? 'Unassigned' }} · {{ ucfirst($d->device_type) }} ({{ strtoupper($d->connection_type) }})</div>
                                </td>
                                <td class="noc-table-td num-mono">
                                    <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $d->ip_address ?? '—' }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $d->mac_address }}</div>
                                </td>
                                <td class="noc-table-td">
                                    <x-noc.status-badge :status="$d->is_online ? 'online' : 'offline'" :pulse="$d->is_online" />
                                    <div class="text-[10px] font-mono text-slate-400 mt-1">{{ $d->online_source }}</div>
                                </td>
                                <td class="noc-table-td num-mono">
                                    <div class="text-sky-600 dark:text-sky-400 font-semibold">&darr; {{ Formatters::rate($d->download_bps) }}</div>
                                    <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($d->upload_bps) }}</div>
                                </td>
                                <td class="noc-table-td num-mono">
                                    <div>{{ Formatters::bytes($d->total_download_bytes) }}</div>
                                    <div class="text-slate-400">{{ Formatters::bytes($d->total_upload_bytes) }}</div>
                                </td>
                                <td class="noc-table-td text-right">
                                    @if (! $d->is_known || ! $d->client_id)
                                        @can('clients.manage')
                                            <button wire:click="openQuickAssign({{ $d->id }})" class="noc-btn-secondary py-1.5 px-3 text-[11px]">Identify</button>
                                        @endcan
                                    @else
                                        <span class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">Known</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-noc.empty-state title="No devices match" message="Try adjusting your search or filter criteria." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($assigningDeviceId)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Identify &amp; Assign Device</h3>
                    <button wire:click="$set('assigningDeviceId', null)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form wire:submit="saveQuickAssign" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Device Friendly Name</label>
                        <input type="text" wire:model="assignDeviceName" class="noc-input" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Assign to Client</label>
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
