@php
    use App\Support\Formatters;
    $avatarPalette = [
        'from-indigo-500 to-blue-600',
        'from-sky-500 to-cyan-500',
        'from-emerald-500 to-teal-500',
        'from-violet-500 to-purple-600',
        'from-amber-500 to-orange-500',
        'from-rose-500 to-pink-600',
    ];
@endphp
<div class="space-y-6">
    {{-- Page Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Clients &amp; Household Devices</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Organize multiple devices per person for fair bandwidth sharing, presence tracking, and access governance.</p>
        </div>
        @can('clients.manage')
            <div class="flex items-center gap-2.5">
                <button wire:click="openAddDevice" class="noc-btn-secondary">
                    <i data-lucide="smartphone" class="w-3.5 h-3.5 text-sky-500"></i>
                    <span>Add Device</span>
                </button>
                <button wire:click="openCreateClient" class="noc-btn-primary">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                    <span>Add Client</span>
                </button>
            </div>
        @endcan
    </div>

    {{-- Unified Sleek Horizontal Search & Filter Toolbar --}}
    <div class="noc-card p-3 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
        <div class="relative flex-1">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
            <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search client, device name, IP, or MAC address..." class="noc-input pl-10">
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <select wire:model.live="statusFilter" class="noc-input sm:w-44">
                <option value="all">All Statuses</option>
                <option value="active">Active Clients</option>
                <option value="suspended">Suspended Only</option>
            </select>
        </div>
    </div>

    {{-- Unknown / Unassigned Devices Callout --}}
    @if ($unassignedDevices->isNotEmpty())
        <div class="noc-card border-amber-500/30 bg-amber-500/[0.04] dark:bg-amber-500/[0.06] p-5 space-y-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <div class="h-8 w-8 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                        <i data-lucide="shield-alert" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 class="text-xs font-bold text-amber-800 dark:text-amber-300">Unassigned / Unknown Devices ({{ $unassignedDevices->count() }})</h3>
                        <p class="text-[11px] text-amber-700/80 dark:text-amber-400/80">Assign unrecognized devices to a household member to enforce fair-usage policies.</p>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach ($unassignedDevices as $uDev)
                    <div class="p-3.5 rounded-xl bg-white dark:bg-[#111827] border border-amber-500/25 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $uDev->name }}</div>
                            <div class="text-[11px] num-mono text-slate-500 mt-0.5">{{ $uDev->mac_address }} · {{ $uDev->ip_address ?? 'No IP' }}</div>
                        </div>
                        @can('clients.manage')
                            <button wire:click="openEditDevice({{ $uDev->id }})" class="noc-btn-secondary py-1.5 px-3 text-[11px] shrink-0">Assign</button>
                        @endcan
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Client Groups --}}
    <div class="space-y-4">
        @forelse ($clients as $idx => $client)
            @php
                $onlineDevs = $client->devices->where('is_online', true)->count();
                $totalDlRate = $client->devices->sum('download_bps');
                $totalUlRate = $client->devices->sum('upload_bps');
                $activePolicy = $client->bandwidthAssignments->first()?->policy;
                $clientInitials = collect(explode(' ', trim($client->name)))->filter()->map(fn ($p) => strtoupper(substr($p, 0, 1)))->take(2)->implode('');
                $grad = $avatarPalette[$idx % count($avatarPalette)];
            @endphp
            <div class="noc-card overflow-hidden">
                {{-- Client Group Header --}}
                <div class="px-5 py-4 bg-slate-50/60 dark:bg-[#161F30]/60 border-b border-slate-200/70 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div class="h-10 w-10 rounded-full bg-gradient-to-br {{ $grad }} text-white text-xs font-bold flex items-center justify-center shrink-0 shadow-sm">
                            {{ $clientInitials }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-bold text-slate-900 dark:text-white">{{ $client->name }}</span>
                                <x-noc.status-badge :status="$client->status" />
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono uppercase font-semibold bg-slate-200/70 dark:bg-white/[0.07] text-slate-600 dark:text-slate-300">{{ $client->priority }}</span>
                                @if ($activePolicy)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 ring-1 ring-indigo-500/20">
                                        {{ $activePolicy->name }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-[11px] num-mono text-slate-500 dark:text-slate-400 mt-0.5">
                                <strong class="text-slate-700 dark:text-slate-200">{{ $onlineDevs }}/{{ $client->devices->count() }}</strong> devices online
                                <span class="mx-1.5 opacity-40">·</span>
                                <span class="text-sky-600 dark:text-sky-400">&darr; {{ Formatters::rate($totalDlRate) }}</span>
                                <span class="mx-1 opacity-40">/</span>
                                <span class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($totalUlRate) }}</span>
                            </div>
                        </div>
                    </div>

                    {{-- Compact Icon-Based Action Buttons with Tooltips --}}
                    <div class="flex items-center gap-1">
                        @can('clients.manage')
                            <button wire:click="openAddDevice({{ $client->id }})" title="Add Device to {{ $client->name }}" class="noc-icon-btn">
                                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                            </button>
                            <button wire:click="openEditClient({{ $client->id }})" title="Edit Client" class="noc-icon-btn">
                                <i data-lucide="pencil" class="w-4 h-4"></i>
                            </button>
                        @endcan
                        @can('clients.suspend')
                            @if ($client->isSuspended())
                                <button wire:click="restoreClient({{ $client->id }})" title="Restore Client Access" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/20 ring-1 ring-emerald-500/25 transition cursor-pointer">
                                    <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                                    <span>Restore</span>
                                </button>
                            @else
                                <button wire:click="promptSuspend({{ $client->id }})" title="Suspend Client Access" class="noc-icon-btn-danger">
                                    <i data-lucide="shield-ban" class="w-4 h-4"></i>
                                </button>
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
                                    <th class="noc-table-th">Presence</th>
                                    <th class="noc-table-th">Live Rate</th>
                                    <th class="noc-table-th">Volume</th>
                                    <th class="noc-table-th">Last Seen (WIB)</th>
                                    <th class="noc-table-th text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($client->devices as $dev)
                                    <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                        <td class="noc-table-td">
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $dev->name }}</div>
                                            <div class="text-[10px] font-mono uppercase text-slate-400 mt-0.5">{{ $dev->device_type }} · {{ $dev->connection_type }}</div>
                                        </td>
                                        <td class="noc-table-td num-mono">
                                            <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $dev->ip_address ?? '—' }}</div>
                                            <div class="text-[10px] text-slate-400">{{ $dev->mac_address }}</div>
                                        </td>
                                        <td class="noc-table-td">
                                            <x-noc.status-badge :status="$dev->is_online ? 'online' : 'offline'" :pulse="$dev->is_online" />
                                            <div class="text-[10px] font-mono text-slate-400 mt-1">{{ $dev->online_source }}</div>
                                        </td>
                                        <td class="noc-table-td num-mono">
                                            <div class="text-sky-600 dark:text-sky-400 font-semibold">&darr; {{ Formatters::rate($dev->download_bps) }}</div>
                                            <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($dev->upload_bps) }}</div>
                                        </td>
                                        <td class="noc-table-td num-mono">
                                            <div class="text-slate-700 dark:text-slate-200">&darr; {{ Formatters::bytes($dev->total_download_bytes) }}</div>
                                            <div class="text-slate-400">&uarr; {{ Formatters::bytes($dev->total_upload_bytes) }}</div>
                                        </td>
                                        <td class="noc-table-td num-mono text-[11px] text-slate-500">
                                            {{ Formatters::jakartaTime($dev->last_seen_at, 'd M H:i') }}
                                        </td>
                                        <td class="noc-table-td text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-0.5">
                                                <button wire:click="$set('historyDeviceId', {{ $dev->id }})" title="Connection History" class="noc-icon-btn">
                                                    <i data-lucide="history" class="w-3.5 h-3.5"></i>
                                                </button>
                                                @can('clients.manage')
                                                    <button wire:click="openEditDevice({{ $dev->id }})" title="Edit / Reassign Device" class="noc-icon-btn">
                                                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                                    </button>
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="px-5 py-6 text-xs text-slate-500">No devices assigned to this client yet.</div>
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
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingClientId ? 'Edit Client' : 'Add New Client' }}</h3>
                    <button type="button" wire:click="$set('showClientModal', false)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form wire:submit="saveClient" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Full Name</label>
                        <input type="text" wire:model="clientName" class="noc-input" required>
                        @error('clientName') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Email (optional)</label>
                            <input type="email" wire:model="clientEmail" class="noc-input">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Priority</label>
                            <select wire:model="clientPriority" class="noc-input">
                                <option value="high">High</option>
                                <option value="normal">Normal</option>
                                <option value="low">Low</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Notes</label>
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
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingDeviceId ? 'Edit / Assign Device' : 'Add Client Device' }}</h3>
                    <button type="button" wire:click="$set('showDeviceModal', false)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form wire:submit="saveDevice" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Assign to Client</label>
                        <select wire:model="deviceClientId" class="noc-input">
                            <option value="">-- Unassigned --</option>
                            @foreach ($allClients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Device Name</label>
                        <input type="text" wire:model="deviceName" class="noc-input" placeholder="e.g., Renzo MacBook Pro" required>
                        @error('deviceName') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">MAC Address</label>
                            <input type="text" wire:model="deviceMac" class="noc-input font-mono" placeholder="AA:BB:CC:DD:EE:FF" required>
                            @error('deviceMac') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Static / LAN IP</label>
                            <input type="text" wire:model="deviceIp" class="noc-input font-mono" placeholder="192.168.88.50">
                            @error('deviceIp') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Device Type</label>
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
                            <label class="block text-xs font-semibold mb-1.5">Connection</label>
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
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-2xl p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Connection History — {{ $historyDevice->name }}</h3>
                        <p class="text-[11px] num-mono text-slate-500 mt-0.5">{{ $historyDevice->mac_address }} · {{ $historyDevice->ip_address }}</p>
                    </div>
                    <button wire:click="$set('historyDeviceId', null)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <div class="overflow-x-auto max-h-80 rounded-xl border border-slate-200/70 dark:border-white/[0.06]">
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
                                    <td class="noc-table-td num-mono">{{ Formatters::jakartaTime($conn->connected_at, 'd M Y H:i') }}</td>
                                    <td class="noc-table-td num-mono">{{ $conn->disconnected_at ? Formatters::jakartaTime($conn->disconnected_at, 'd M H:i') : 'Active' }}</td>
                                    <td class="noc-table-td num-mono">{{ Formatters::uptime($conn->duration_seconds) }}</td>
                                    <td class="noc-table-td num-mono">{{ Formatters::bytes($conn->rx_bytes) }} / {{ Formatters::bytes($conn->tx_bytes) }}</td>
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
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-4 border-rose-500/40">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-rose-500/12 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <i data-lucide="shield-ban" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Confirm Client Suspension</h3>
                        <p class="text-[11px] text-slate-500">Adds client IPs to <code class="font-mono">nc-suspended-clients</code></p>
                    </div>
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    All devices assigned to this client will be blocked from outbound internet traffic (or dry-run simulated in Mock Mode).
                </p>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Reason (logged in audit trail)</label>
                    <input type="text" wire:model="suspendReason" class="noc-input" placeholder="e.g., Temporary pause / abuse investigation">
                </div>
                <div class="flex justify-end gap-2 pt-1">
                    <button wire:click="$set('confirmSuspendClientId', null)" class="noc-btn-secondary">Cancel</button>
                    <button wire:click="confirmSuspend" class="noc-btn-danger">Confirm Suspend</button>
                </div>
            </div>
        </div>
    @endif
</div>
