@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Bandwidth Management & Fair Usage QoS</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Per-person multi-device grouping prevents a single resident from saturating the 300 Mbps link. All changes require validation & preview before applying.</p>
        </div>
        @can('bandwidth.manage')
            <div class="flex items-center gap-2">
                <button wire:click="openAssignModal" class="noc-btn-secondary">
                    <i data-lucide="code-2" class="w-3.5 h-3.5"></i> Preview & Assign Policy
                </button>
                <button wire:click="openCreatePolicy" class="noc-btn-primary">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> New Policy
                </button>
            </div>
        @endcan
    </div>

    {{-- Global Capacity & Technical Guardrails --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
        <x-noc.stat-card label="ISP Download Capacity" :value="config('netcontrol.isp.download_mbps', 300).' Mbps'" subtext="Recommended parent ceiling: 285 Mbps (95%)" icon="arrow-down" badge="BASELINE" badgeStatus="info" />
        <x-noc.stat-card label="ISP Upload Capacity" :value="config('netcontrol.isp.upload_mbps') ? config('netcontrol.isp.upload_mbps').' Mbps' : 'Unmeasured'" subtext="Measure physical fiber upload before tightening UL queues" icon="arrow-up" :badge="config('netcontrol.isp.upload_mbps') ? 'MEASURED' : 'MEASURE FIRST'" :badgeStatus="config('netcontrol.isp.upload_mbps') ? 'connected' : 'warning'" />
        <x-noc.stat-card label="Active Queue Assignments" :value="$assignments->where('is_active', true)->count()" subtext="Non-overlapping target validation enforced" icon="layers" badge="FASTTRACK AWARE" badgeStatus="warning" />
    </div>

    {{-- FastTrack & Per-User Fairness Engineering Advisory --}}
    <div class="noc-card border-sky-500/30 bg-sky-500/5 p-3.5 text-xs text-slate-700 dark:text-slate-300 flex items-start gap-2.5">
        <i data-lucide="info" class="w-4 h-4 text-sky-500 shrink-0 mt-0.5"></i>
        <div class="space-y-1">
            <div class="font-semibold text-slate-900 dark:text-white">MikroTik QoS Engineering Guardrails</div>
            <p class="text-[11px] text-slate-600 dark:text-slate-400">
                1) <strong>FastTrack</strong> rules bypass Simple Queues &amp; Queue Trees — exclude queued LAN subnets from FastTrack when enabling physical shaping.
                2) <strong>Per-User Fairness</strong> combines all device IPs owned by one client into a single Simple Queue target list so a user with 3 devices cannot claim 3× bandwidth.
                3) Every policy assignment validates non-overlapping IPs and shows exact RouterOS configuration preview before dispatch.
            </p>
        </div>
    </div>

    {{-- Policies Table --}}
    <div class="noc-card overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Bandwidth Policies</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Policy</th>
                        <th class="noc-table-th">Scope / Type</th>
                        <th class="noc-table-th">Max Limit (DL / UL)</th>
                        <th class="noc-table-th">Min Guaranteed</th>
                        <th class="noc-table-th">Priority / Strategy</th>
                        <th class="noc-table-th">Schedule</th>
                        <th class="noc-table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($policies as $policy)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="noc-table-td">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $policy->name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $policy->assignments_count }} assignment(s)</div>
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">
                                <span class="uppercase">{{ str_replace('_', ' ', $policy->scope) }}</span>
                                <div class="text-slate-400">{{ str_replace('_', ' ', $policy->policy_type) }}</div>
                            </td>
                            <td class="noc-table-td font-mono font-semibold">
                                <span class="text-sky-600 dark:text-sky-400">{{ $policy->downloadLimitMbps() }}M</span> /
                                <span class="text-emerald-600 dark:text-emerald-400">{{ $policy->uploadLimitMbps() }}M</span>
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">
                                {{ $policy->min_download_kbps ? round($policy->min_download_kbps / 1000, 1).'M / '.round(($policy->min_upload_kbps ?? 0) / 1000, 1).'M' : 'Best effort' }}
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">
                                P{{ $policy->priority }} · {{ $policy->queue_strategy }}
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">
                                {{ $policy->schedule_enabled ? $policy->schedule_start_time.'–'.$policy->schedule_end_time : 'Always' }}
                            </td>
                            <td class="noc-table-td text-right space-x-2 whitespace-nowrap">
                                @can('bandwidth.manage')
                                    <button wire:click="openAssignModal({{ $policy->id }})" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline cursor-pointer">Assign</button>
                                    <button wire:click="openEditPolicy({{ $policy->id }})" class="text-[11px] text-slate-600 dark:text-slate-300 hover:underline cursor-pointer">Edit</button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Active Queue Assignments --}}
    <div class="noc-card overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Active Queue Assignments &amp; RouterOS Preview</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Queue Name</th>
                        <th class="noc-table-th">Target Owner</th>
                        <th class="noc-table-th">Target IPs</th>
                        <th class="noc-table-th">Policy</th>
                        <th class="noc-table-th">Sync Status</th>
                        <th class="noc-table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($assignments as $a)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="noc-table-td font-mono font-semibold text-slate-900 dark:text-white">{{ $a->router_queue_name }}</td>
                            <td class="noc-table-td">{{ $a->client?->name ?? $a->device?->name ?? 'Global LAN' }}</td>
                            <td class="noc-table-td font-mono text-[10px]">{{ implode(', ', $a->target_addresses ?? []) }}</td>
                            <td class="noc-table-td">{{ $a->policy?->name }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$a->sync_status" /></td>
                            <td class="noc-table-td text-right">
                                @can('bandwidth.manage')
                                    <button wire:click="removeAssignment({{ $a->id }})" class="text-[11px] text-rose-600 dark:text-rose-400 hover:underline cursor-pointer">Remove</button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-noc.empty-state title="No queue assignments" message="Assign a bandwidth policy to a client or device to generate RouterOS queues." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Create/Edit Policy Modal --}}
    @if ($showPolicyModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4 overflow-y-auto">
            <div class="noc-card w-full max-w-lg p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingPolicyId ? 'Edit Bandwidth Policy' : 'Create Bandwidth Policy' }}</h3>
                <form wire:submit="savePolicy" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Policy Name</label>
                        <input type="text" wire:model="name" class="noc-input" required placeholder="e.g., Standard Household 35M/10M">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">Scope</label>
                            <select wire:model="scope" class="noc-input">
                                <option value="per_user">Per User (Multi-Device Group)</option>
                                <option value="per_device">Per Device</option>
                                <option value="global">Global Parent</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Policy Type</label>
                            <select wire:model="policyType" class="noc-input">
                                <option value="fair_usage">Fair Usage</option>
                                <option value="max_bandwidth">Maximum Bandwidth</option>
                                <option value="guaranteed">Minimum Guaranteed</option>
                                <option value="priority">Priority Management</option>
                                <option value="scheduled">Scheduled Bandwidth</option>
                                <option value="boost">Temporary Boost (2h)</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">Max Download (Mbps)</label>
                            <input type="number" wire:model="downloadMbps" min="1" max="1000" class="noc-input font-mono" required>
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Max Upload (Mbps)</label>
                            <input type="number" wire:model="uploadMbps" min="1" max="1000" class="noc-input font-mono" required>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">Min DL (Mbps)</label>
                            <input type="number" wire:model="minDownloadMbps" min="1" class="noc-input font-mono" placeholder="Optional">
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Min UL (Mbps)</label>
                            <input type="number" wire:model="minUploadMbps" min="1" class="noc-input font-mono" placeholder="Optional">
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Priority (1=High..8)</label>
                            <input type="number" wire:model="priority" min="1" max="8" class="noc-input font-mono" required>
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs">
                        <input type="checkbox" wire:model.live="scheduleEnabled" class="rounded">
                        <span>Enable scheduled active window</span>
                    </label>
                    @if ($scheduleEnabled)
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium mb-1">Start (WIB)</label>
                                <input type="time" wire:model="scheduleStartTime" class="noc-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1">End (WIB)</label>
                                <input type="time" wire:model="scheduleEndTime" class="noc-input">
                            </div>
                        </div>
                    @endif
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showPolicyModal', false)" class="noc-btn-secondary">Cancel</button>
                        <button type="submit" class="noc-btn-primary">Save Policy</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Assign & Preview Configuration Modal --}}
    @if ($showAssignModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4 overflow-y-auto">
            <div class="noc-card w-full max-w-2xl p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Preview &amp; Apply Bandwidth Policy</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Policy</label>
                        <select wire:model.live="assignPolicyId" class="noc-input">
                            @foreach ($policies as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->scope }})</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($selectedPolicy?->scope === 'per_user')
                        <div>
                            <label class="block text-xs font-medium mb-1">Client (All devices grouped)</label>
                            <select wire:model.live="assignClientId" class="noc-input">
                                <option value="">Select client...</option>
                                @foreach ($clients as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->devices_count }} devices)</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($selectedPolicy?->scope === 'per_device')
                        <div>
                            <label class="block text-xs font-medium mb-1">Device</label>
                            <select wire:model.live="assignDeviceId" class="noc-input">
                                <option value="">Select device...</option>
                                @foreach ($devices as $d)
                                    <option value="{{ $d->id }}">{{ $d->name }} ({{ $d->ip_address }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div>
                    <button type="button" wire:click="generatePreview" class="noc-btn-secondary">
                        <i data-lucide="eye" class="w-3.5 h-3.5"></i> Validate &amp; Generate RouterOS Preview
                    </button>
                </div>

                @if ($previewResult)
                    <div class="space-y-3 border-t border-slate-200 dark:border-slate-800 pt-3">
                        @if (! empty($previewResult['errors']))
                            <div class="rounded-md bg-rose-500/10 border border-rose-500/30 p-3 text-xs text-rose-700 dark:text-rose-300 space-y-1">
                                <div class="font-bold">Validation Failed — Cannot Apply</div>
                                @foreach ($previewResult['errors'] as $err)
                                    <div>&bull; {{ $err }}</div>
                                @endforeach
                            </div>
                        @endif

                        @if (! empty($previewResult['warnings']))
                            <div class="rounded-md bg-amber-500/10 border border-amber-500/30 p-3 text-[11px] text-amber-800 dark:text-amber-300 space-y-1">
                                @foreach ($previewResult['warnings'] as $w)
                                    <div>&bull; {{ $w }}</div>
                                @endforeach
                            </div>
                        @endif

                        <div>
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">RouterOS CLI Equivalent Preview</div>
                            <pre class="p-3 rounded-md bg-slate-950 text-emerald-300 font-mono text-[11px] overflow-x-auto">{{ $previewResult['cli_preview'] }}</pre>
                        </div>
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('showAssignModal', false)" class="noc-btn-secondary">Cancel</button>
                    <button type="button" wire:click="applyAssignment" @disabled(! ($previewResult['valid'] ?? false)) class="noc-btn-primary">
                        Apply Configuration
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
