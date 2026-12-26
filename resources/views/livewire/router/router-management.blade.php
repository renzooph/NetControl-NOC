@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">{{ $router?->name ?? 'Router Management' }}</h2>
                <x-noc.status-badge :status="$router?->status ?? 'not_connected'" :pulse="true" />
            </div>
            <p class="text-xs num-mono text-slate-500 dark:text-slate-400 mt-1">
                Identity: {{ $router?->identity ?? 'N/A' }} · RouterOS: {{ $router?->ros_version ?? 'N/A' }} · VPN: {{ $router?->vpn_ip }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button wire:click="testConnection" wire:loading.attr="disabled" class="noc-btn-secondary">
                <i data-lucide="plug-zap" class="w-3.5 h-3.5 text-indigo-500"></i>
                <span>Test Connection</span>
            </button>
            @can('monitoring.poll')
                <button wire:click="pollRouter" class="noc-btn-secondary">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-sky-500"></i>
                    <span>Sync Now</span>
                </button>
            @endcan
            @can('router.reboot')
                <button wire:click="$set('showRebootModal', true)" class="noc-btn-danger">
                    <i data-lucide="power" class="w-3.5 h-3.5"></i>
                    <span>Reboot MikroTik</span>
                </button>
            @endcan
        </div>
    </div>

    {{-- Connection Test Result Banner --}}
    @if ($testResult)
        <div class="noc-card p-5 border {{ $testResult['success'] ? 'border-emerald-500/35 bg-emerald-500/[0.04]' : 'border-rose-500/35 bg-rose-500/[0.04]' }} space-y-3">
            <div class="flex items-center justify-between gap-3">
                <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $testResult['message'] }}</span>
                <x-noc.status-badge :status="$testResult['status']" />
            </div>
            @if (! empty($testResult['checks']))
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 pt-1">
                    @foreach ($testResult['checks'] as $checkKey => $check)
                        <div class="text-[11px] font-mono flex items-center justify-between gap-2 bg-white dark:bg-[#111827] px-3 py-2 rounded-xl border border-slate-200/70 dark:border-white/[0.06]">
                            <span class="truncate">{{ $checkKey }}: {{ $check['detail'] }}</span>
                            <x-noc.status-badge :status="$check['status']" />
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{-- Router KPI Row --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3.5">
        <x-noc.stat-card label="CPU Load" :value="number_format($latestMetric?->cpu_load_percent ?? 0, 1).'%'" icon="cpu" accent="violet" :progress="$latestMetric?->cpu_load_percent ?? 0" />
        <x-noc.stat-card label="RAM Usage" :value="number_format($latestMetric?->memory_used_percent ?? 0, 1).'%'" :subtext="Formatters::bytes($latestMetric?->memory_used_bytes).' / '.Formatters::bytes($latestMetric?->memory_total_bytes)" icon="memory-stick" accent="sky" :progress="$latestMetric?->memory_used_percent ?? 0" />
        <x-noc.stat-card label="Uptime" :value="Formatters::uptime($router?->uptime_seconds)" icon="clock" accent="emerald" />
        <x-noc.stat-card label="Temperature" :value="$latestMetric?->temperature_c ? $latestMetric->temperature_c.'°C' : 'N/A'" icon="thermometer" accent="amber" />
        <x-noc.stat-card label="Active Conns" :value="number_format($latestMetric?->active_connections ?? 0)" icon="activity" accent="indigo" />
    </div>

    {{-- Segmented Tabs --}}
    <div class="noc-tabs">
        @foreach (['overview' => 'Interfaces & VPN', 'leases' => 'DHCP Leases ('.$leases->count().')', 'connections' => 'Active Connections', 'queues' => 'Router Queues', 'config' => 'Connection & Credentials'] as $key => $label)
            <button wire:click="$set('activeTab', '{{ $key }}')" class="noc-tab {{ $activeTab === $key ? 'noc-tab-active' : 'noc-tab-inactive' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'overview')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Interface</th>
                            <th class="noc-table-th">Role</th>
                            <th class="noc-table-th">Status</th>
                            <th class="noc-table-th">IP / MAC</th>
                            <th class="noc-table-th">RX / TX Rate</th>
                            <th class="noc-table-th">Total Volume</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($interfaces as $iface)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-mono font-bold text-slate-900 dark:text-white">{{ $iface->name }} <span class="text-slate-400 font-normal">({{ $iface->type }})</span></td>
                                <td class="noc-table-td"><span class="px-2 py-0.5 rounded-md bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 font-mono uppercase text-[10px] font-semibold">{{ $iface->role }}</span></td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$iface->status" :pulse="$iface->running" /></td>
                                <td class="noc-table-td num-mono text-[11px]">{{ $iface->ip_address ?? '—' }}<div class="text-slate-400 text-[10px]">{{ $iface->mac_address }}</div></td>
                                <td class="noc-table-td num-mono">
                                    <div class="text-sky-600 dark:text-sky-400 font-semibold">&darr; {{ Formatters::rate($iface->rx_bps) }}</div>
                                    <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($iface->tx_bps) }}</div>
                                </td>
                                <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ Formatters::bytes($iface->rx_bytes_total) }} / {{ Formatters::bytes($iface->tx_bytes_total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'leases')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">IP Address</th>
                            <th class="noc-table-th">MAC Address</th>
                            <th class="noc-table-th">Hostname / Owner</th>
                            <th class="noc-table-th">Status</th>
                            <th class="noc-table-th">Expires</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leases as $lease)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono font-bold text-slate-900 dark:text-white">{{ $lease->ip_address }}</td>
                                <td class="noc-table-td num-mono">{{ $lease->mac_address }}</td>
                                <td class="noc-table-td">{{ $lease->hostname ?? '—' }} <span class="text-slate-400">({{ $lease->clientDevice?->client?->name ?? 'Unassigned' }})</span></td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$lease->status === 'bound' ? 'connected' : 'warning'" :label="strtoupper($lease->status)" /></td>
                                <td class="noc-table-td num-mono text-slate-500">{{ $lease->expires_after ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'connections')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Protocol</th>
                            <th class="noc-table-th">Source</th>
                            <th class="noc-table-th">Destination</th>
                            <th class="noc-table-th">State</th>
                            <th class="noc-table-th">Timeout</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($activeConnections as $c)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-mono uppercase font-semibold">{{ $c['protocol'] }}</td>
                                <td class="noc-table-td num-mono">{{ $c['src'] }}</td>
                                <td class="noc-table-td num-mono">{{ $c['dst'] }}</td>
                                <td class="noc-table-td font-mono">{{ $c['state'] }}</td>
                                <td class="noc-table-td num-mono text-slate-500">{{ $c['timeout'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="noc-table-td text-center text-slate-400">No active connections returned.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'queues')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Queue Name</th>
                            <th class="noc-table-th">Targets</th>
                            <th class="noc-table-th">Max Limit (UL/DL)</th>
                            <th class="noc-table-th">Priority</th>
                            <th class="noc-table-th">Mode</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($queues as $q)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-mono font-bold text-slate-900 dark:text-white">{{ $q['name'] }}</td>
                                <td class="noc-table-td num-mono text-[10px] text-slate-500">{{ $q['target'] }}</td>
                                <td class="noc-table-td num-mono font-semibold">{{ $q['max_limit'] }}</td>
                                <td class="noc-table-td num-mono">{{ $q['priority'] }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$q['is_simulated'] ? 'simulated' : 'connected'" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="noc-table-td text-center text-slate-400">No queues active on router.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'config')
        <div class="noc-card p-6 max-w-4xl space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">MikroTik Connection Setup &amp; Auto-Detect Wizard</h3>
                    <p class="text-xs text-slate-500 mt-1">Configure RouterOS v7 REST API credentials (encrypted at rest), then run <strong>Test Connection &amp; Auto-Detect</strong> to pull RouterOS version, board model, uptime, and available WAN/LAN interfaces.</p>
                </div>
                <button type="button" wire:click="testAndAutoDetect" wire:loading.attr="disabled" class="noc-btn-primary shrink-0">
                    <i data-lucide="radar" class="w-4 h-4"></i>
                    <span>Test Connection &amp; Auto-Detect</span>
                </button>
            </div>

            {{-- Auto-Detected Hardware & Interface Mapper --}}
            @if ($detectedHardware)
                <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/[0.05] p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-xs font-bold text-emerald-700 dark:text-emerald-300 flex items-center gap-2">
                            <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                            <span>Detected Hardware: {{ $detectedHardware['board_name'] ?: $detectedHardware['identity'] }}</span>
                        </div>
                        <span class="text-[11px] font-mono text-slate-500">
                            RouterOS {{ $detectedHardware['ros_version'] ?? 'unknown' }} · Uptime {{ Formatters::uptime($detectedHardware['uptime_seconds'] ?? 0) }}
                        </span>
                    </div>

                    @if (! empty($detectedInterfaces))
                        <div class="space-y-2">
                            <div class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">Available Interfaces — One-Click WAN / LAN Mapping:</div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                @foreach ($detectedInterfaces as $dif)
                                    <div class="rounded-xl bg-white dark:bg-[#111827] border border-slate-200/70 dark:border-white/[0.06] px-3 py-2 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="text-xs font-mono font-bold text-slate-900 dark:text-white truncate">{{ $dif['name'] }}</div>
                                            <div class="text-[10px] font-mono text-slate-400">{{ $dif['type'] }} · {{ strtoupper($dif['status']) }}</div>
                                        </div>
                                        <div class="flex items-center gap-1 shrink-0">
                                            <button type="button" wire:click="mapDetectedInterface('wan', '{{ $dif['name'] }}')" class="px-2 py-1 rounded-lg text-[10px] font-mono font-semibold {{ $wanInterface === $dif['name'] ? 'bg-sky-600 text-white' : 'bg-sky-500/10 text-sky-600 dark:text-sky-400 hover:bg-sky-500/20' }} cursor-pointer">WAN</button>
                                            <button type="button" wire:click="mapDetectedInterface('lan', '{{ $dif['name'] }}')" class="px-2 py-1 rounded-lg text-[10px] font-mono font-semibold {{ $lanInterface === $dif['name'] ? 'bg-emerald-600 text-white' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-500/20' }} cursor-pointer">LAN</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <form wire:submit="saveConnectionConfig" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Router Display Name</label>
                        <input type="text" wire:model="routerName" class="noc-input" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Router Model / Board Name</label>
                        <input type="text" wire:model="routerModel" class="noc-input font-mono" placeholder="Auto-populated on detect (e.g., RB750Gr3)">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Provider Driver</label>
                        <select wire:model="driver" class="noc-input font-mono">
                            <option value="mikrotik">mikrotik (RouterOS REST API)</option>
                            <option value="mock">mock (Demo / Simulation Mode)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">WAN Interface Name</label>
                        <input type="text" wire:model="wanInterface" class="noc-input font-mono" placeholder="e.g., ether1 or pppoe-out1" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">LAN Interface Name</label>
                        <input type="text" wire:model="lanInterface" class="noc-input font-mono" placeholder="e.g., bridge or bridge-lan" required>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3.5">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">REST API Host</label>
                        <input type="text" wire:model="host" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">VPN IP (WireGuard)</label>
                        <input type="text" wire:model="vpnIp" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">REST Port</label>
                        <input type="number" wire:model="restPort" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Timeout (s)</label>
                        <input type="number" wire:model="timeoutSeconds" min="2" max="60" class="noc-input font-mono" required>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 pt-3 border-t border-slate-200/70 dark:border-white/[0.06]">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Monitoring Account (Read-Only)</label>
                        <input type="text" wire:model="monitorUsername" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Monitoring Password (blank to keep)</label>
                        <input type="password" wire:model="monitorPassword" class="noc-input" placeholder="Encrypted at rest">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Control Account (Least-Privilege)</label>
                        <input type="text" wire:model="controlUsername" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Control Password (blank to keep)</label>
                        <input type="password" wire:model="controlPassword" class="noc-input" placeholder="Encrypted at rest">
                    </div>
                </div>
                <div class="flex flex-wrap gap-5 text-xs font-medium">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="useHttps" class="rounded"> Use HTTPS (Recommended)
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="verifySsl" class="rounded"> Verify TLS Certificate
                    </label>
                </div>
                @can('router.configure')
                    <div class="flex flex-wrap items-center gap-2.5 pt-2">
                        <button type="submit" class="noc-btn-primary">Save Connection Settings</button>
                        <button type="button" wire:click="testAndAutoDetect" class="noc-btn-secondary">Test Connection &amp; Auto-Detect</button>
                    </div>
                @else
                    <div class="text-xs text-amber-600 dark:text-amber-400">Only Super Admin can modify router connection credentials.</div>
                @endcan
            </form>
        </div>
    @endif

    {{-- Reboot Confirmation Dialog --}}
    @if ($showRebootModal)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-4 border-rose-500/40">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-rose-500/12 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Are you sure you want to reboot MikroTik?</h3>
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    This action may temporarily disconnect all users on the home network. NetControl NOC will automatically schedule post-reboot reconnect verification and log the result.
                    @if ($router?->isMockMode())
                        <span class="block mt-2 font-mono text-amber-600 dark:text-amber-400">Simulation Mode: dry-run verification will execute without affecting physical hardware.</span>
                    @endif
                </p>
                <div class="flex justify-end gap-2 pt-2">
                    <button wire:click="$set('showRebootModal', false)" class="noc-btn-secondary">Cancel</button>
                    <button wire:click="confirmReboot" class="noc-btn-danger">Confirm Reboot</button>
                </div>
            </div>
        </div>
    @endif
</div>
