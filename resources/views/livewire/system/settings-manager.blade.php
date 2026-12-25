<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">System Settings &amp; Integrations</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Manage ISP baselines, monitoring intervals, retention limits, and inspect live integration health.</p>
    </div>

    {{-- Integration Health Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="noc-card p-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl bg-indigo-500/12 text-indigo-600 dark:text-indigo-400 flex items-center justify-center"><i data-lucide="router" class="w-4 h-4"></i></div>
                <div>
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Router Provider</div>
                    <div class="text-[11px] font-mono text-slate-500">{{ strtoupper($router?->driver ?? 'mock') }}</div>
                </div>
            </div>
            <x-noc.status-badge :status="$router?->status ?? 'not_connected'" />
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
        <div class="noc-card p-6 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">General &amp; Network Baseline</h3>
            <div>
                <label class="block text-xs font-semibold mb-1.5">Application Name</label>
                <input type="text" wire:model="appName" class="noc-input" required>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1.5">Display Timezone (DB always stores UTC)</label>
                <input type="text" wire:model="displayTimezone" class="noc-input font-mono" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold mb-1.5">ISP Download (Mbps)</label>
                    <input type="number" step="0.1" wire:model="ispDownloadMbps" class="noc-input font-mono" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">ISP Upload (Mbps)</label>
                    <input type="number" step="0.1" wire:model="ispUploadMbps" class="noc-input font-mono" placeholder="Unmeasured">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1.5">Bandwidth Alert Threshold (%)</label>
                <input type="number" wire:model="bandwidthThreshold" min="20" max="100" class="noc-input font-mono" required>
            </div>
        </div>

        <div class="noc-card p-6 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Monitoring Intervals &amp; Retention</h3>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">Heartbeat (s)</label>
                    <input type="number" wire:model="intervalHeartbeat" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">CPU/RAM (s)</label>
                    <input type="number" wire:model="intervalMetrics" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">WAN Traffic (s)</label>
                    <input type="number" wire:model="intervalTraffic" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">Clients (s)</label>
                    <input type="number" wire:model="intervalClients" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1.5">Device Health (s)</label>
                    <input type="number" wire:model="intervalDevices" class="noc-input font-mono">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 pt-2 border-t border-slate-200/70 dark:border-white/[0.06]">
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Metrics Retention (days)</label>
                    <input type="number" wire:model="dataRetentionDays" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Backup Snapshots Kept</label>
                    <input type="number" wire:model="backupRetentionCount" class="noc-input font-mono">
                </div>
            </div>
            <div class="pt-2">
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
</div>
