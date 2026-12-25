@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $router?->name ?? 'Router Management' }}</h2>
                <x-noc.status-badge :status="$router?->status ?? 'not_connected'" />
            </div>
            <p class="text-xs font-mono text-slate-500 dark:text-slate-400 mt-0.5">
                Identity: {{ $router?->identity ?? 'N/A' }} · RouterOS: {{ $router?->ros_version ?? 'N/A' }} · VPN IP: {{ $router?->vpn_ip }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button wire:click="testConnection" wire:loading.attr="disabled" class="noc-btn-secondary">
                <i data-lucide="plug-zap" class="w-3.5 h-3.5"></i> Test Connection
            </button>
            @can('monitoring.poll')
                <button wire:click="pollRouter" class="noc-btn-secondary">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sync Now
                </button>
            @endcan
            @can('router.reboot')
                <button wire:click="$set('showRebootModal', true)" class="noc-btn-danger">
                    <i data-lucide="power" class="w-3.5 h-3.5"></i> Reboot MikroTik
                </button>
            @endcan
        </div>
    </div>

    {{-- Test Connection Output --}}
    @if ($testResult)
        <div class="noc-card p-4 border {{ $testResult['success'] ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-rose-500/40 bg-rose-500/5' }} space-y-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold">{{ $testResult['message'] }}</span>
                <x-noc.status-badge :status="$testResult['status']" />
            </div>
            @if (! empty($testResult['checks']))
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-2">
                    @foreach ($testResult['checks'] as $checkKey => $check)
                        <div class="text-[11px] font-mono flex items-center justify-between bg-white/70 dark:bg-slate-900/70 px-2.5 py-1.5 rounded border border-slate-200 dark:border-slate-800">
                            <span>{{ $checkKey }}: {{ $check['detail'] }}</span>
                            <x-noc.status-badge :status="$check['status']" />
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{-- Router KPI Row --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <x-noc.stat-card label="CPU Load" :value="number_format($latestMetric?->cpu_load_percent ?? 0, 1).'%'" icon="cpu" />
        <x-noc.stat-card label="RAM Usage" :value="number_format($latestMetric?->memory_used_percent ?? 0, 1).'%'" :subtext="Formatters::bytes($latestMetric?->memory_used_bytes).' / '.Formatters::bytes($latestMetric?->memory_total_bytes)" icon="memory-stick" />
        <x-noc.stat-card label="Uptime" :value="Formatters::uptime($router?->uptime_seconds)" icon="clock" />
        <x-noc.stat-card label="Temperature" :value="$latestMetric?->temperature_c ? $latestMetric->temperature_c.'°C' : 'N/A'" icon="thermometer" />
        <x-noc.stat-card label="Active Conns" :value="number_format($latestMetric?->active_connections ?? 0)" icon="activity" />
    </div>

    {{-- Navigation Tabs --}}
    <div class="flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
        @foreach (['overview' => 'Interfaces & VPN', 'leases' => 'DHCP Leases ('.$leases->count().')', 'connections' => 'Active Connections', 'queues' => 'Router Queues', 'config' => 'Connection & Credentials'] as $key => $label)
            <button wire:click="$set('activeTab', '{{ $key }}')" class="px-3.5 py-2 text-xs font-semibold border-b-2 transition cursor-pointer {{ $activeTab === $key ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'overview')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Interface</th>
                        <th class="noc-table-th">Role</th>
                        <th class="noc-table-th">Status</th>
                        <th class="noc-table-th">IP / MAC</th>
                        <th class="noc-table-th">RX / TX Rate</th>
                        <th class="noc-table-th">Total RX / TX</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($interfaces as $iface)
                        <tr>
                            <td class="noc-table-td font-mono font-semibold text-slate-900 dark:text-white">{{ $iface->name }} <span class="text-slate-400 font-normal">({{ $iface->type }})</span></td>
                            <td class="noc-table-td font-mono uppercase">{{ $iface->role }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$iface->status" /></td>
                            <td class="noc-table-td font-mono text-[11px]">{{ $iface->ip_address ?? '—' }}<div class="text-slate-400">{{ $iface->mac_address }}</div></td>
                            <td class="noc-table-td font-mono">
                                <span class="text-sky-600 dark:text-sky-400">&darr; {{ Formatters::rate($iface->rx_bps) }}</span><br>
                                <span class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($iface->tx_bps) }}</span>
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::bytes($iface->rx_bytes_total) }} / {{ Formatters::bytes($iface->tx_bytes_total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($activeTab === 'leases')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">IP Address</th>
                        <th class="noc-table-th">MAC Address</th>
                        <th class="noc-table-th">Hostname / Owner</th>
                        <th class="noc-table-th">Lease Status</th>
                        <th class="noc-table-th">Expires</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($leases as $lease)
                        <tr>
                            <td class="noc-table-td font-mono font-semibold">{{ $lease->ip_address }}</td>
                            <td class="noc-table-td font-mono">{{ $lease->mac_address }}</td>
                            <td class="noc-table-td">{{ $lease->hostname ?? '—' }} <span class="text-slate-400">({{ $lease->clientDevice?->client?->name ?? 'Unassigned' }})</span></td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$lease->status === 'bound' ? 'connected' : 'warning'" :label="strtoupper($lease->status)" /></td>
                            <td class="noc-table-td font-mono">{{ $lease->expires_after ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($activeTab === 'connections')
        <div class="noc-card overflow-x-auto">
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
                        <tr>
                            <td class="noc-table-td font-mono uppercase">{{ $c['protocol'] }}</td>
                            <td class="noc-table-td font-mono">{{ $c['src'] }}</td>
                            <td class="noc-table-td font-mono">{{ $c['dst'] }}</td>
                            <td class="noc-table-td font-mono">{{ $c['state'] }}</td>
                            <td class="noc-table-td font-mono">{{ $c['timeout'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="noc-table-td text-center text-slate-400">No active connections returned.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @elseif ($activeTab === 'queues')
        <div class="noc-card overflow-x-auto">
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
                        <tr>
                            <td class="noc-table-td font-mono font-semibold">{{ $q['name'] }}</td>
                            <td class="noc-table-td font-mono text-[10px]">{{ $q['target'] }}</td>
                            <td class="noc-table-td font-mono">{{ $q['max_limit'] }}</td>
                            <td class="noc-table-td font-mono">{{ $q['priority'] }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$q['is_simulated'] ? 'simulated' : 'connected'" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="noc-table-td text-center text-slate-400">No queues active on router.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @elseif ($activeTab === 'config')
        <div class="noc-card p-5 max-w-3xl space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">MikroTik RouterOS REST API Connection (Private WireGuard VPN Only)</h3>
                <p class="text-xs text-slate-500 mt-0.5">Switching between <code class="font-mono">mock</code> and <code class="font-mono">mikrotik</code> requires zero code changes. Separate read-only and control accounts are enforced and encrypted at rest. Saving does NOT auto-modify router configuration.</p>
            </div>
            <form wire:submit="saveConnectionConfig" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Provider Driver</label>
                        <select wire:model="driver" class="noc-input font-mono">
                            <option value="mock">mock (Simulation Mode)</option>
                            <option value="mikrotik">mikrotik (RouterOS REST API)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">VPN IP (WireGuard)</label>
                        <input type="text" wire:model="vpnIp" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">LAN Gateway IP</label>
                        <input type="text" wire:model="lanIp" class="noc-input font-mono" required>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">REST API Host</label>
                        <input type="text" wire:model="host" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">REST API Port</label>
                        <input type="number" wire:model="restPort" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Timeout (seconds)</label>
                        <input type="number" wire:model="timeoutSeconds" min="2" max="60" class="noc-input font-mono" required>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-200 dark:border-slate-800">
                    <div>
                        <label class="block text-xs font-medium mb-1">Monitoring Account (Read-Only)</label>
                        <input type="text" wire:model="monitorUsername" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Monitoring Password (leave blank to keep)</label>
                        <input type="password" wire:model="monitorPassword" class="noc-input" placeholder="Encrypted at rest">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Control Account (Least-Privilege)</label>
                        <input type="text" wire:model="controlUsername" class="noc-input font-mono" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Control Password (leave blank to keep)</label>
                        <input type="password" wire:model="controlPassword" class="noc-input" placeholder="Encrypted at rest">
                    </div>
                </div>
                <div class="flex flex-wrap gap-5 text-xs">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model="useHttps" class="rounded"> Use HTTPS (Recommended)
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model="verifySsl" class="rounded"> Verify TLS Certificate
                    </label>
                </div>
                @can('router.configure')
                    <div class="flex items-center gap-2 pt-2">
                        <button type="submit" class="noc-btn-primary">Save Connection Settings</button>
                        <button type="button" wire:click="testConnection" class="noc-btn-secondary">Test Connection</button>
                    </div>
                @else
                    <div class="text-xs text-amber-600">Only Super Admin can modify router connection credentials.</div>
                @endcan
            </form>
        </div>
    @endif

    {{-- Reboot Confirmation Dialog (Section 5 Module E) --}}
    @if ($showRebootModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4">
            <div class="noc-card w-full max-w-md p-6 space-y-4 border-rose-500/40">
                <div class="flex items-center gap-2.5 text-rose-600 dark:text-rose-400">
                    <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                    <h3 class="text-sm font-bold">Are you sure you want to reboot MikroTik?</h3>
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    This action may temporarily disconnect all users on the home network. After dispatch, NetControl NOC will automatically run a reconnect verification check and log the result.
                    @if ($router?->isMockMode())
                        <span class="block mt-2 font-mono text-amber-600 dark:text-amber-400">Note: Currently in Simulation Mode — dry-run verification will execute without affecting physical hardware.</span>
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
