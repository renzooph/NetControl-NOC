<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">System Settings &amp; Operations</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Control Simulation Mode, dynamic ISP capacity, security session timeout, and alerting thresholds.</p>
    </div>

    {{-- Simulation Mode Toggle & Purge Demo Data Card --}}
    <div class="noc-card p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-5 border-indigo-500/20">
        <div class="flex items-start gap-3.5">
            <div class="h-11 w-11 rounded-2xl flex items-center justify-center shrink-0 {{ $simulationMode ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400' : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' }}">
                <i data-lucide="{{ $simulationMode ? 'flask-conical' : 'router' }}" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="flex items-center gap-2.5">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Operating Mode (Simulation vs Production)</h3>
                    <x-noc.status-badge :status="$simulationMode ? 'simulated' : 'connected'" :label="$simulationMode ? 'DEMO / SIMULATION ON' : 'PRODUCTION MODE'" />
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-2xl leading-relaxed">
                    Turn <strong>Simulation Mode OFF</strong> to switch to the real MikroTik RouterOS REST API driver with clean empty states until your router is connected. Use <strong>Clear Simulated/Demo Data</strong> to remove seeded sample clients, policies, alerts, and telemetry safely.
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <button type="button" wire:click="toggleSimulationMode" class="{{ $simulationMode ? 'noc-btn-primary' : 'noc-btn-secondary' }}">
                <i data-lucide="power" class="w-3.5 h-3.5"></i>
                <span>{{ $simulationMode ? 'Turn OFF Simulation Mode' : 'Enable Demo / Simulation Mode' }}</span>
            </button>
            <button type="button" wire:click="$set('showPurgeModal', true)" class="noc-btn-danger">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                <span>Clear Simulated/Demo Data</span>
            </button>
        </div>
    </div>

    {{-- Integration Health Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="noc-card p-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl bg-indigo-500/12 text-indigo-600 dark:text-indigo-400 flex items-center justify-center"><i data-lucide="router" class="w-4 h-4"></i></div>
                <div>
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Router Driver</div>
                    <div class="text-[11px] font-mono text-slate-500">{{ $simulationMode ? 'MOCK' : 'MIKROTIK REST' }}</div>
                </div>
            </div>
            <x-noc.status-badge :status="$simulationMode ? 'simulated' : ($router?->status ?? 'not_connected')" />
        </div>
        <div class="noc-card p-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl bg-violet-500/12 text-violet-600 dark:text-violet-400 flex items-center justify-center"><i data-lucide="shield" class="w-4 h-4"></i></div>
                <div>
                    <div class="text-xs font-bold text-slate-900 dark:text-white">WireGuard VPN</div>
                    <div class="text-[11px] font-mono text-slate-500">{{ $vpn['subnet'] }}</div>
                </div>
            </div>
            <x-noc.status-badge :status="$vpn['status']" />
        </div>
        <div class="noc-card p-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl bg-sky-500/12 text-sky-600 dark:text-sky-400 flex items-center justify-center"><i data-lucide="send" class="w-4 h-4"></i></div>
                <div>
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Telegram Bot</div>
                    <div class="text-[11px] font-mono text-slate-500">{{ $telegram?->last_test_status ?? 'Not tested' }}</div>
                </div>
            </div>
            <x-noc.status-badge :status="$telegram?->is_enabled ? 'connected' : 'offline'" :label="$telegram?->is_enabled ? 'ENABLED' : 'OFF'" />
        </div>
        <div class="noc-card p-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl bg-emerald-500/12 text-emerald-600 dark:text-emerald-400 flex items-center justify-center"><i data-lucide="activity" class="w-4 h-4"></i></div>
                <div>
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Prometheus</div>
                    <div class="text-[11px] font-mono text-slate-500">GET /metrics</div>
                </div>
            </div>
            <x-noc.status-badge :status="config('netcontrol.prometheus.enabled') ? 'connected' : 'offline'" :label="config('netcontrol.prometheus.enabled') ? 'ACTIVE' : 'OFF'" />
        </div>
    </div>

    <form wire:submit="saveSettings" class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Dynamic ISP & Network Profile --}}
        <div class="noc-card p-6 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">General &amp; Dynamic ISP Capacity</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Application Name</label>
                    <input type="text" wire:model="appName" class="noc-input" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Display Timezone</label>
                    <input type="text" wire:model="displayTimezone" class="noc-input font-mono" required>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1.5">ISP Provider Name</label>
                <input type="text" wire:model="ispName" class="noc-input" placeholder="e.g., Biznet, IndiHome, Indosat HiFi" required>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Download Ceiling (Mbps)</label>
                    <input type="number" step="0.1" wire:model.live="ispDownloadMbps" class="noc-input font-mono" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Upload Ceiling (Mbps)</label>
                    <input type="number" step="0.1" wire:model.live="ispUploadMbps" class="noc-input font-mono" placeholder="Unmeasured">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Parent Queue Ratio (%)</label>
                    <input type="number" min="50" max="100" wire:model.live="parentQueueRatio" class="noc-input font-mono" required>
                </div>
            </div>
            <div class="noc-card-subtle px-3.5 py-2.5 text-[11px] font-mono text-sky-600 dark:text-sky-400">
                Recommended Parent Queue: <strong>{{ round(((float) $ispDownloadMbps) * ((int) $parentQueueRatio / 100), 1) }} Mbps DL</strong>
                @if ($ispUploadMbps !== '' && is_numeric($ispUploadMbps))
                    · <strong>{{ round(((float) $ispUploadMbps) * ((int) $parentQueueRatio / 100), 1) }} Mbps UL</strong>
                @endif
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Bandwidth Alert Threshold (%)</label>
                    <input type="number" wire:model="bandwidthThreshold" min="20" max="100" class="noc-input font-mono" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Idle Session Timeout (min)</label>
                    <input type="number" wire:model="idleSessionTimeout" min="5" max="1440" class="noc-input font-mono" required>
                </div>
            </div>
        </div>

        {{-- Notifications, Alert Thresholds & Monitoring Intervals --}}
        <div class="noc-card p-6 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Notifications &amp; Alert Thresholds</h3>
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="sendTestTelegram" class="noc-btn-secondary py-1.5 px-3 text-[11px]">
                        <i data-lucide="send" class="w-3 h-3 text-sky-500"></i> Send Test Alert
                    </button>
                    <a href="{{ route('alerts.index') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Bot Token &rarr;</a>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">Offline Retries</label>
                    <input type="number" min="1" max="20" wire:model="alertFailureThreshold" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">High CPU (%)</label>
                    <input type="number" min="30" max="100" wire:model="alertCpuWarning" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">High RAM (%)</label>
                    <input type="number" min="30" max="100" wire:model="alertRamWarning" class="noc-input font-mono">
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                <input type="checkbox" wire:model="alertBruteForceTelegram" class="rounded">
                <span>Send Telegram alert when Brute-Force Login Lockout is triggered</span>
            </label>

            <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.06] space-y-3">
                <div class="text-xs font-bold text-slate-700 dark:text-slate-300">Polling Intervals (sec) &amp; Retention</div>
                <div class="grid grid-cols-3 sm:grid-cols-5 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-semibold mb-1">Heartbeat</label>
                        <input type="number" wire:model="intervalHeartbeat" class="noc-input font-mono px-2.5 py-2">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold mb-1">CPU/RAM</label>
                        <input type="number" wire:model="intervalMetrics" class="noc-input font-mono px-2.5 py-2">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold mb-1">Traffic</label>
                        <input type="number" wire:model="intervalTraffic" class="noc-input font-mono px-2.5 py-2">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold mb-1">Clients</label>
                        <input type="number" wire:model="intervalClients" class="noc-input font-mono px-2.5 py-2">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold mb-1">Devices</label>
                        <input type="number" wire:model="intervalDevices" class="noc-input font-mono px-2.5 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Metrics Retention (days)</label>
                        <input type="number" wire:model="dataRetentionDays" class="noc-input font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Backup Snapshots Kept</label>
                        <input type="number" wire:model="backupRetentionCount" class="noc-input font-mono">
                    </div>
                </div>
            </div>

            <div class="pt-1">
                <button type="submit" class="noc-btn-primary">Save All Settings</button>
            </div>
        </div>
    </form>

    {{-- Application Logs Tail --}}
    <div class="noc-card p-5 space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Application Log Tail</h3>
            <span class="text-[10px] font-mono text-slate-400">storage/logs/laravel.log</span>
        </div>
        <pre class="p-4 rounded-xl bg-[#0B101B] text-slate-300 border border-white/[0.07] font-mono text-[11px] overflow-x-auto max-h-60 leading-relaxed">{{ ! empty($logLines) ? implode("\n", $logLines) : 'No application errors logged.' }}</pre>
    </div>

    {{-- Purge Simulated/Demo Data Confirmation Modal --}}
    @if ($showPurgeModal)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-4 border-rose-500/40">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-rose-500/12 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <i data-lucide="trash-2" class="w-5 h-5"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Clear Simulated / Demo Data?</h3>
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    This will permanently delete all seeded mock clients, mock devices, simulated metrics, mock alerts, mock events, and demo policies, and switch NetControl NOC to <strong>Production Mode</strong>. Your administrator accounts, roles, audit logs, and system settings will NOT be affected.
                </p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('showPurgeModal', false)" class="noc-btn-secondary">Cancel</button>
                    <button type="button" wire:click="confirmPurgeDemoData" class="noc-btn-danger">Confirm Purge &amp; Switch to Production</button>
                </div>
            </div>
        </div>
    @endif
</div>
