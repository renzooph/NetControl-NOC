@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Client & Multi-Device Management</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Group household devices per person for fair bandwidth control, presence tracking, and access governance.</p>
        </div>
        @can('clients.manage')
            <div class="flex items-center gap-2">
                <button wire:click="openAddDevice" class="noc-btn-secondary">
                    <i data-lucide="smartphone" class="w-3.5 h-3.5"></i> Add Device
                </button>
                <button wire:click="openCreateClient" class="noc-btn-primary">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Add Client
                </button>
            </div>
        @endcan
    </div>

    {{-- Filters --}}
    <div class="noc-card p-3 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-[220px]">
            <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search client, device name, IP, or MAC address..." class="noc-input">
        </div>
        <select wire:model.live="statusFilter" class="noc-input w-40">
            <option value="all">All Status</option>
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
        </select>
    </div>

    {{-- Unassigned / Unknown Devices Banner --}}
    @if ($unassignedDevices->isNotEmpty())
        <div class="noc-card border-amber-500/40 bg-amber-500/5 p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i data-lucide="shield-alert" class="w-4 h-4 text-amber-500"></i>
                    <h3 class="text-xs font-bold text-amber-800 dark:text-amber-300 uppercase tracking-wider">Unassigned / Unknown Devices Detected ({{ $unassignedDevices->count() }})</h3>
                </div>
                <span class="text-[11px] text-amber-700 dark:text-amber-400">Assign to a client to identify and apply fair-usage policy.</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5">
                @foreach ($unassignedDevices as $uDev)
                    <div class="p-3 rounded-md bg-white dark:bg-slate-900 border border-amber-500/30 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-slate-900 dark:text-white truncate">{{ $uDev->name }}</div>
                            <div class="text-[10px] font-mono text-slate-500">{{ $uDev->mac_address }} · {{ $uDev->ip_address ?? 'No IP' }}</div>
                        </div>
                        @can('clients.manage')
                            <button wire:click="openEditDevice({{ $uDev->id }})" class="noc-btn-secondary text-[11px] py-1 px-2 shrink-0">Assign</button>
                        @endcan
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Clients Cards + Nested Devices Tree --}}
    <div class="space-y-3.5">
        @forelse ($clients as $client)
            @php
                $onlineDevs = $client->devices->where('is_online', true)->count();
                $totalDlRate = $client->devices->sum('download_bps');
                $totalUlRate = $client->devices->sum('upload_bps');
                $activePolicy = $client->bandwidthAssignments->first()?->policy;
            @endphp
            <div class="noc-card overflow-hidden">
                <div class="px-4 py-3 bg-slate-50/70 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="h-8 w-8 rounded-full bg-slate-200 dark:bg-slate-800 flex items-center justify-center text-xs font-bold text-slate-700 dark:text-slate-200">
                            {{ strtoupper(substr($client->name, 0, 2)) }}
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-bold text-slate-900 dark:text-white">{{ $client->name }}</span>
                                <x-noc.status-badge :status="$client->status" />
                                <span class="text-[10px] font-mono uppercase px-1.5 py-0.5 rounded bg-slate-200/70 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{ $client->priority }}</span>
                                @if ($activePolicy)
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-sky-500/10 text-sky-700 dark:text-sky-300 border border-sky-500/20">
                                        {{ $activePolicy->name }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400">
                                {{ $onlineDevs }}/{{ $client->devices->count() }} devices online · Live: &darr; {{ Formatters::rate($totalDlRate) }} / &uarr; {{ Formatters::rate($totalUlRate) }}
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5">
                        @can('clients.manage')
                            <button wire:click="openAddDevice({{ $client->id }})" class="noc-btn-secondary py-1 px-2.5 text-[11px]">+ Device</button>
                            <button wire:click="openEditClient({{ $client->id }})" class="noc-btn-secondary py-1 px-2.5 text-[11px]">Edit</button>
                        @endcan
                        @can('clients.suspend')
                            @if ($client->isSuspended())
                                <button wire:click="restoreClient({{ $client->id }})" class="noc-btn-primary py-1 px-2.5 text-[11px]">Restore</button>
                            @else
                                <button wire:click="promptSuspend({{ $client->id }})" class="noc-btn-danger py-1 px-2.5 text-[11px]">Suspend</button>
                            @endif
                        @endcan
                    </div>
                </div>

                @if ($client->devices->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr>
                                    <th class="noc-table-th">Device</th>
                                    <th class="noc-table-th">IP / MAC</th>
                                    <th class="noc-table-th">Presence (ARP/Traffic)</th>
                                    <th class="noc-table-th">Live Rate</th>
                                    <th class="noc-table-th">Total Volume</th>
                                    <th class="noc-table-th">Last Seen (WIB)</th>
                                    <th class="noc-table-th text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($client->devices as $dev)
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                        <td class="noc-table-td">
                                            <div class="font-semibold text-slate-900 dark:text-white">{{ $dev->name }}</div>
                                            <div class="text-[10px] font-mono uppercase text-slate-400">{{ $dev->device_type }} · {{ $dev->connection_type }}</div>
                                        </td>
                                        <td class="noc-table-td font-mono">
                                            <div>{{ $dev->ip_address ?? '—' }}</div>
                                            <div class="text-[10px] text-slate-400">{{ $dev->mac_address }}</div>
                                        </td>
                                        <td class="noc-table-td">
                                            <x-noc.status-badge :status="$dev->is_online ? 'online' : 'offline'" />
                                            <div class="text-[10px] font-mono text-slate-400 mt-0.5">src: {{ $dev->online_source }}</div>
                                        </td>
                                        <td class="noc-table-td font-mono">
                                            <div class="text-sky-600 dark:text-sky-400">&darr; {{ Formatters::rate($dev->download_bps) }}</div>
                                            <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($dev->upload_bps) }}</div>
                                        </td>
                                        <td class="noc-table-td font-mono">
                                            <div>&darr; {{ Formatters::bytes($dev->total_download_bytes) }}</div>
                                            <div class="text-slate-400">&uarr; {{ Formatters::bytes($dev->total_upload_bytes) }}</div>
                                        </td>
                                        <td class="noc-table-td font-mono text-[11px]">
                                            {{ Formatters::jakartaTime($dev->last_seen_at, 'd M H:i') }}
                                        </td>
                                        <td class="noc-table-td text-right space-x-1 whitespace-nowrap">
                                            <button wire:click="$set('historyDeviceId', {{ $dev->id }})" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline cursor-pointer">History</button>
                                            @can('clients.manage')
                                                <button wire:click="openEditDevice({{ $dev->id }})" class="text-[11px] text-slate-600 dark:text-slate-300 hover:underline cursor-pointer">Edit</button>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="px-4 py-5 text-xs text-slate-500">No devices assigned to this client yet.</div>
                @endif
            </div>
        @empty
            <div class="noc-card">
                <x-noc.empty-state icon="users" title="No clients found" message="Add household members and assign their smartphones, laptops, and workstations." />
            </div>
        @endforelse
    </div>

    {{-- Client Create/Edit Modal --}}
    @if ($showClientModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4">
            <div class="noc-card w-full max-w-md p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingClientId ? 'Edit Client' : 'Add New Client' }}</h3>
                <form wire:submit="saveClient" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Full Name</label>
                        <input type="text" wire:model="clientName" class="noc-input" required>
                        @error('clientName') <span class="text-[11px] text-rose-500">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">Email (optional)</label>
                            <input type="email" wire:model="clientEmail" class="noc-input">
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Priority</label>
                            <select wire:model="clientPriority" class="noc-input">
                                <option value="high">High</option>
                                <option value="normal">Normal</option>
                                <option value="low">Low</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Notes</label>
                        <textarea wire:model="clientNotes" rows="2" class="noc-input"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showClientModal', false)" class="noc-btn-secondary">Cancel</button>
                        <button type="submit" class="noc-btn-primary">Save Client</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Device Create/Edit Modal --}}
    @if ($showDeviceModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4">
            <div class="noc-card w-full max-w-md p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingDeviceId ? 'Edit / Assign Device' : 'Add Client Device' }}</h3>
                <form wire:submit="saveDevice" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Assign to Client</label>
                        <select wire:model="deviceClientId" class="noc-input">
                            <option value="">-- Unassigned --</option>
                            @foreach ($allClients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Device Name</label>
                        <input type="text" wire:model="deviceName" class="noc-input" placeholder="e.g., Renzo MacBook Pro" required>
                        @error('deviceName') <span class="text-[11px] text-rose-500">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">MAC Address</label>
                            <input type="text" wire:model="deviceMac" class="noc-input font-mono" placeholder="AA:BB:CC:DD:EE:FF" required>
                            @error('deviceMac') <span class="text-[11px] text-rose-500">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Static / LAN IP</label>
                            <input type="text" wire:model="deviceIp" class="noc-input font-mono" placeholder="192.168.88.50">
                            @error('deviceIp') <span class="text-[11px] text-rose-500">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">Device Type</label>
                            <select wire:model="deviceType" class="noc-input">
                                <option value="smartphone">Smartphone</option>
                                <option value="laptop">Laptop</option>
                                <option value="tablet">Tablet</option>
                                <option value="desktop">Desktop</option>
                                <option value="tv">Smart TV</option>
                                <option value="iot">IoT / Camera</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Connection Type</label>
                            <select wire:model="deviceConnectionType" class="noc-input">
                                <option value="wifi">WiFi</option>
                                <option value="ethernet">Ethernet (Wired)</option>
                                <option value="unknown">Unknown</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showDeviceModal', false)" class="noc-btn-secondary">Cancel</button>
                        <button type="submit" class="noc-btn-primary">Save Device</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Connection History Modal --}}
    @if ($historyDevice)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4">
            <div class="noc-card w-full max-w-2xl p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Connection History — {{ $historyDevice->name }}</h3>
                        <p class="text-[11px] font-mono text-slate-500">{{ $historyDevice->mac_address }} · {{ $historyDevice->ip_address }}</p>
                    </div>
                    <button wire:click="$set('historyDeviceId', null)" class="noc-btn-secondary py-1 px-2">Close</button>
                </div>
                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr>
                                <th class="noc-table-th">Connected (WIB)</th>
                                <th class="noc-table-th">Disconnected</th>
                                <th class="noc-table-th">Duration</th>
                                <th class="noc-table-th">Volume (DL / UL)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($historyDevice->connections as $conn)
                                <tr>
                                    <td class="noc-table-td font-mono">{{ Formatters::jakartaTime($conn->connected_at, 'd M Y H:i') }}</td>
                                    <td class="noc-table-td font-mono">{{ $conn->disconnected_at ? Formatters::jakartaTime($conn->disconnected_at, 'd M H:i') : 'Active' }}</td>
                                    <td class="noc-table-td font-mono">{{ Formatters::uptime($conn->duration_seconds) }}</td>
                                    <td class="noc-table-td font-mono">{{ Formatters::bytes($conn->rx_bytes) }} / {{ Formatters::bytes($conn->tx_bytes) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="noc-table-td text-center text-slate-400">No session history recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- Suspend Confirmation Modal --}}
    @if ($confirmSuspendClientId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4">
            <div class="noc-card w-full max-w-md p-5 space-y-4 border-rose-500/40">
                <h3 class="text-sm font-bold text-rose-600 dark:text-rose-400">Confirm Client Suspension</h3>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Suspending this client will add all of their device IP addresses to the MikroTik <code class="font-mono">nc-suspended-clients</code> address list (or run a dry-run in Simulation Mode).
                </p>
                <div>
                    <label class="block text-xs font-medium mb-1">Reason (recorded in audit log)</label>
                    <input type="text" wire:model="suspendReason" class="noc-input" placeholder="e.g., Temporary pause / abuse investigation">
                </div>
                <div class="flex justify-end gap-2">
                    <button wire:click="$set('confirmSuspendClientId', null)" class="noc-btn-secondary">Cancel</button>
                    <button wire:click="confirmSuspend" class="noc-btn-danger">Confirm Suspend</button>
                </div>
            </div>
        </div>
    @endif
</div>
