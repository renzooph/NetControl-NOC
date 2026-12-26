@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Bandwidth &amp; Fair Usage QoS</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Per-person multi-device grouping keeps one resident from saturating the fiber line. Every rule is validated and previewed prior to dispatch.</p>
        </div>
        @can('bandwidth.manage')
            <div class="flex flex-wrap items-center gap-2.5">
                <button wire:click="openIspModal" class="noc-btn-secondary">
                    <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-sky-500"></i>
                    <span>Edit ISP Capacity</span>
                </button>
                <button wire:click="openAssignModal" class="noc-btn-secondary">
                    <i data-lucide="code-2" class="w-3.5 h-3.5 text-indigo-500"></i>
                    <span>Preview &amp; Assign</span>
                </button>
                <button wire:click="openCreatePolicy" class="noc-btn-primary">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>New Policy</span>
                </button>
            </div>
        @endcan
    </div>

    {{-- Dynamic KPI Summary --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <x-noc.stat-card
            :label="$currentIspName.' · Download Ceiling'"
            :value="$currentIspDownloadMbps.' Mbps'"
            :subtext="'Recommended parent queue: '.$recommendedParentDl.' Mbps ('.$currentParentRatio.'%)'"
            icon="arrow-down-circle"
            accent="sky"
            badge="DYNAMIC"
            badgeStatus="info"
        />
        <x-noc.stat-card
            :label="$currentIspName.' · Upload Ceiling'"
            :value="$currentIspUploadMbps ? $currentIspUploadMbps.' Mbps' : 'Unmeasured'"
            :subtext="$recommendedParentUl ? 'Recommended parent queue: '.$recommendedParentUl.' Mbps ('.$currentParentRatio.'%)' : 'Click Edit ISP Capacity to configure measured upload'"
            icon="arrow-up-circle"
            accent="emerald"
            :badge="$currentIspUploadMbps ? 'CONFIGURED' : 'UNMEASURED'"
            :badgeStatus="$currentIspUploadMbps ? 'connected' : 'warning'"
        />
        <x-noc.stat-card
            label="Active Queue Assignments"
            :value="$assignments->where('is_active', true)->count()"
            subtext="Non-overlapping IP validation & FastTrack guardrails"
            icon="layers"
            accent="violet"
            badge="VALIDATED"
            badgeStatus="connected"
        />
    </div>

    {{-- Engineering Advisory --}}
    <div class="noc-card border-indigo-500/20 bg-indigo-500/[0.04] dark:bg-indigo-500/[0.07] p-4 flex items-start gap-3">
        <div class="h-8 w-8 rounded-xl bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
            <i data-lucide="sparkles" class="w-4 h-4"></i>
        </div>
        <div class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
            <strong class="text-slate-900 dark:text-white">MikroTik QoS Guardrails:</strong>
            Exclude queued LAN subnets from <code class="font-mono text-indigo-600 dark:text-indigo-400">fasttrack-connection</code> before production shaping. Per-user policies combine all device IPs per person under a single parent Simple Queue for true household fairness.
        </div>
    </div>

    {{-- Policies Table --}}
    <div class="noc-card overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Bandwidth Policies</h3>
            <span class="text-[11px] font-mono text-slate-400">{{ $policies->count() }} configured</span>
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
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                            <td class="noc-table-td">
                                <div class="font-bold text-slate-900 dark:text-white">{{ $policy->name }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $policy->assignments_count }} active assignment(s)</div>
                            </td>
                            <td class="noc-table-td">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono uppercase font-semibold bg-indigo-500/10 text-indigo-700 dark:text-indigo-300">{{ str_replace('_', ' ', $policy->scope) }}</span>
                                <div class="text-[10px] font-mono text-slate-400 mt-1">{{ str_replace('_', ' ', $policy->policy_type) }}</div>
                            </td>
                            <td class="noc-table-td num-mono font-bold">
                                <span class="text-sky-600 dark:text-sky-400">{{ $policy->downloadLimitMbps() }}M</span>
                                <span class="text-slate-400 mx-0.5">/</span>
                                <span class="text-emerald-600 dark:text-emerald-400">{{ $policy->uploadLimitMbps() }}M</span>
                            </td>
                            <td class="noc-table-td num-mono text-[11px] text-slate-500">
                                {{ $policy->min_download_kbps ? round($policy->min_download_kbps / 1000, 1).'M / '.round(($policy->min_upload_kbps ?? 0) / 1000, 1).'M' : 'Best effort' }}
                            </td>
                            <td class="noc-table-td num-mono text-[11px]">
                                <span class="px-2 py-0.5 rounded-md bg-violet-500/10 text-violet-700 dark:text-violet-300 font-semibold">P{{ $policy->priority }}</span>
                                <span class="text-slate-400 ml-1">{{ $policy->queue_strategy }}</span>
                            </td>
                            <td class="noc-table-td num-mono text-[11px] text-slate-500">
                                {{ $policy->schedule_enabled ? $policy->schedule_start_time.'–'.$policy->schedule_end_time : 'Always' }}
                            </td>
                            <td class="noc-table-td text-right whitespace-nowrap">
                                @can('bandwidth.manage')
                                    <div class="inline-flex items-center gap-0.5">
                                        <button wire:click="openAssignModal({{ $policy->id }})" title="Preview & Assign Policy" class="noc-icon-btn">
                                            <i data-lucide="send" class="w-3.5 h-3.5"></i>
                                        </button>
                                        <button wire:click="openEditPolicy({{ $policy->id }})" title="Edit Policy" class="noc-icon-btn">
                                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </div>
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
        <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06]">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Active Queue Assignments</h3>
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
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                            <td class="noc-table-td font-mono font-bold text-slate-900 dark:text-white">{{ $a->router_queue_name }}</td>
                            <td class="noc-table-td font-semibold">{{ $a->client?->name ?? $a->device?->name ?? 'Global LAN' }}</td>
                            <td class="noc-table-td num-mono text-[10px] text-slate-500">{{ implode(', ', $a->target_addresses ?? []) }}</td>
                            <td class="noc-table-td">{{ $a->policy?->name }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$a->sync_status" /></td>
                            <td class="noc-table-td text-right">
                                @can('bandwidth.manage')
                                    <button wire:click="removeAssignment({{ $a->id }})" title="Remove Queue Assignment" class="noc-icon-btn-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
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

    {{-- Policy Modal --}}
    @if ($showPolicyModal)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-lg p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingPolicyId ? 'Edit Bandwidth Policy' : 'Create Bandwidth Policy' }}</h3>
                    <button wire:click="$set('showPolicyModal', false)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form wire:submit="savePolicy" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Policy Name</label>
                        <input type="text" wire:model="name" class="noc-input" required placeholder="e.g., Standard Household 35M/10M">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Scope</label>
                            <select wire:model="scope" class="noc-input">
                                <option value="per_user">Per User (Multi-Device Group)</option>
                                <option value="per_device">Per Device</option>
                                <option value="global">Global Parent</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Policy Type</label>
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
                            <label class="block text-xs font-semibold mb-1.5">Max Download (Mbps)</label>
                            <input type="number" wire:model="downloadMbps" min="1" max="1000" class="noc-input font-mono" required>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Max Upload (Mbps)</label>
                            <input type="number" wire:model="uploadMbps" min="1" max="1000" class="noc-input font-mono" required>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Min DL (Mbps)</label>
                            <input type="number" wire:model="minDownloadMbps" min="1" class="noc-input font-mono" placeholder="Optional">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Min UL (Mbps)</label>
                            <input type="number" wire:model="minUploadMbps" min="1" class="noc-input font-mono" placeholder="Optional">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Priority (1..8)</label>
                            <input type="number" wire:model="priority" min="1" max="8" class="noc-input font-mono" required>
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                        <input type="checkbox" wire:model.live="scheduleEnabled" class="rounded">
                        <span>Enable scheduled active window</span>
                    </label>
                    @if ($scheduleEnabled)
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold mb-1.5">Start (WIB)</label>
                                <input type="time" wire:model="scheduleStartTime" class="noc-input">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold mb-1.5">End (WIB)</label>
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

    {{-- Assign & Preview Modal --}}
    @if ($showAssignModal)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-2xl p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Preview &amp; Apply Bandwidth Policy</h3>
                    <button wire:click="$set('showAssignModal', false)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Policy</label>
                        <select wire:model.live="assignPolicyId" class="noc-input">
                            @foreach ($policies as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->scope }})</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($selectedPolicy?->scope === 'per_user')
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Client (All devices grouped)</label>
                            <select wire:model.live="assignClientId" class="noc-input">
                                <option value="">Select client...</option>
                                @foreach ($clients as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->devices_count }} devices)</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($selectedPolicy?->scope === 'per_device')
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Device</label>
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
                        <i data-lucide="eye" class="w-3.5 h-3.5 text-indigo-500"></i>
                        <span>Validate &amp; Generate RouterOS Preview</span>
                    </button>
                </div>

                @if ($previewResult)
                    <div class="space-y-3 border-t border-slate-200/70 dark:border-white/[0.06] pt-4">
                        @if (! empty($previewResult['errors']))
                            <div class="rounded-xl bg-rose-500/10 border border-rose-500/30 p-3.5 text-xs text-rose-700 dark:text-rose-300 space-y-1">
                                <div class="font-bold">Validation Failed — Cannot Apply</div>
                                @foreach ($previewResult['errors'] as $err)
                                    <div>&bull; {{ $err }}</div>
                                @endforeach
                            </div>
                        @endif

                        @if (! empty($previewResult['warnings']))
                            <div class="rounded-xl bg-amber-500/10 border border-amber-500/25 p-3.5 text-[11px] text-amber-800 dark:text-amber-300 space-y-1">
                                @foreach ($previewResult['warnings'] as $w)
                                    <div>&bull; {{ $w }}</div>
                                @endforeach
                            </div>
                        @endif

                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">RouterOS CLI Equivalent Preview</div>
                            <pre class="p-4 rounded-xl bg-[#0B101B] text-emerald-400 border border-white/[0.08] font-mono text-[11px] overflow-x-auto">{{ $previewResult['cli_preview'] }}</pre>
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

    {{-- Inline Edit ISP Capacity Modal --}}
    @if ($showIspModal)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit ISP Capacity &amp; Parent Queue Ratio</h3>
                    <button wire:click="$set('showIspModal', false)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form wire:submit="saveIspCapacity" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">ISP Name</label>
                        <input type="text" wire:model="ispName" class="noc-input" placeholder="e.g., Biznet, IndiHome, Indosat HiFi" required>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Download Ceiling (Mbps)</label>
                            <input type="number" step="0.1" min="1" wire:model.live="ispDownloadMbps" class="noc-input font-mono" required>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Upload Ceiling (Mbps)</label>
                            <input type="number" step="0.1" min="1" wire:model.live="ispUploadMbps" class="noc-input font-mono" placeholder="Unmeasured">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Parent Queue Safety Ratio (%)</label>
                        <input type="number" min="50" max="100" wire:model.live="parentQueueRatio" class="noc-input font-mono" required>
                        <p class="text-[11px] font-mono text-sky-600 dark:text-sky-400 mt-1.5">
                            Calculated Parent DL: {{ round(((float) $ispDownloadMbps) * ((int) $parentQueueRatio / 100), 1) }} Mbps
                            @if ($ispUploadMbps !== '' && is_numeric($ispUploadMbps))
                                · UL: {{ round(((float) $ispUploadMbps) * ((int) $parentQueueRatio / 100), 1) }} Mbps
                            @endif
                        </p>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showIspModal', false)" class="noc-btn-secondary">Cancel</button>
                        <button type="submit" class="noc-btn-primary">Save Capacity</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
