<div class="space-y-5">
    <div>
        <h2 class="text-base font-bold text-slate-900 dark:text-white">System Settings &amp; Integration Status</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Configure polling intervals, ISP baselines, retention policies, and inspect integration health.</p>
    </div>

    {{-- Integration Health Matrix --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="noc-card p-3.5 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold">Router Provider</div>
                <div class="text-[11px] font-mono text-slate-500">{{ strtoupper($router?->driver ?? 'mock') }}</div>
            </div>
            <x-noc.status-badge :status="$router?->status ?? 'not_connected'" />
        </div>
        <div class="noc-card p-3.5 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold">WireGuard VPN</div>
                <div class="text-[11px] font-mono text-slate-500">{{ $vpn['subnet'] }}</div>
            </div>
            <x-noc.status-badge :status="$vpn['status']" />
        </div>
        <div class="noc-card p-3.5 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold">Telegram Bot</div>
                <div class="text-[11px] font-mono text-slate-500">{{ $telegram?->last_test_status ?? 'Not tested' }}</div>
            </div>
            <x-noc.status-badge :status="$telegram?->is_enabled ? 'connected' : 'offline'" :label="$telegram?->is_enabled ? 'ENABLED' : 'DISABLED'" />
        </div>
        <div class="noc-card p-3.5 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold">Prometheus Exporter</div>
                <div class="text-[11px] font-mono text-slate-500">GET /metrics</div>
            </div>
            <x-noc.status-badge :status="config('netcontrol.prometheus.enabled') ? 'connected' : 'offline'" :label="config('netcontrol.prometheus.enabled') ? 'ACTIVE' : 'OFF'" />
        </div>
    </div>

    <form wire:submit="saveSettings" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="noc-card p-5 space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">General &amp; Network Baseline</h3>
            <div>
                <label class="block text-xs font-medium mb-1">Application Name</label>
                <input type="text" wire:model="appName" class="noc-input" required>
            </div>
            <div>
                <label class="block text-xs font-medium mb-1">Display Timezone (DB always stores UTC)</label>
                <input type="text" wire:model="displayTimezone" class="noc-input font-mono" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium mb-1">ISP Download (Mbps)</label>
                    <input type="number" step="0.1" wire:model="ispDownloadMbps" class="noc-input font-mono" required>
                </div>
                <div>
                    <label class="block text-xs font-medium mb-1">ISP Upload (Mbps, blank until measured)</label>
                    <input type="number" step="0.1" wire:model="ispUploadMbps" class="noc-input font-mono" placeholder="Unmeasured">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium mb-1">Bandwidth Utilization Alert Threshold (%)</label>
                <input type="number" wire:model="bandwidthThreshold" min="20" max="100" class="noc-input font-mono" required>
            </div>
        </div>

        <div class="noc-card p-5 space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Monitoring Intervals &amp; Retention</h3>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-medium mb-1">Heartbeat (s)</label>
                    <input type="number" wire:model="intervalHeartbeat" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-medium mb-1">CPU/RAM (s)</label>
                    <input type="number" wire:model="intervalMetrics" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-medium mb-1">WAN Traffic (s)</label>
                    <input type="number" wire:model="intervalTraffic" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-medium mb-1">Clients (s)</label>
                    <input type="number" wire:model="intervalClients" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-medium mb-1">Device Health (s)</label>
                    <input type="number" wire:model="intervalDevices" class="noc-input font-mono">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 pt-2 border-t border-slate-200 dark:border-slate-800">
                <div>
                    <label class="block text-xs font-medium mb-1">Metrics Retention (days)</label>
                    <input type="number" wire:model="dataRetentionDays" class="noc-input font-mono">
                </div>
                <div>
                    <label class="block text-xs font-medium mb-1">Backup Snapshots Kept</label>
                    <input type="number" wire:model="backupRetentionCount" class="noc-input font-mono">
                </div>
            </div>
            <div class="pt-2">
                <button type="submit" class="noc-btn-primary">Save All Settings</button>
            </div>
        </div>
    </form>

    {{-- Application Logs Tail --}}
    <div class="noc-card p-4 space-y-2">
        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Recent Application Log Tail</h3>
        <pre class="p-3 rounded-md bg-slate-950 text-slate-300 font-mono text-[10px] overflow-x-auto max-h-56">{{ ! empty($logLines) ? implode("\n", $logLines) : 'No application errors logged.' }}</pre>
    </div>
</div>
