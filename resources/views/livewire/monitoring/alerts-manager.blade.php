@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div>
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Alerts &amp; Telegram Notification System</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Deduplicated alerting with configurable cooldowns, failure thresholds, acknowledgement workflow, and automatic recovery notifications.</p>
    </div>

    <div class="flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
        @foreach (['alerts' => 'Alert History ('.$alerts->count().')', 'rules' => 'Alert Rules ('.$rules->count().')', 'telegram' => 'Telegram Bot Config', 'logs' => 'Delivery Logs'] as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')" class="px-3.5 py-2 text-xs font-semibold border-b-2 cursor-pointer {{ $tab === $key ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-slate-500' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($tab === 'alerts')
        <div class="flex items-center gap-2">
            <select wire:model.live="statusFilter" class="noc-input w-44">
                <option value="all">All Status</option>
                <option value="active">Active Only</option>
                <option value="acknowledged">Acknowledged</option>
                <option value="resolved">Resolved</option>
            </select>
        </div>

        <div class="noc-card overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Triggered (WIB)</th>
                        <th class="noc-table-th">Severity / Status</th>
                        <th class="noc-table-th">Alert</th>
                        <th class="noc-table-th">Hits</th>
                        <th class="noc-table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($alerts as $alert)
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($alert->triggered_at, 'd M H:i') }}</td>
                            <td class="noc-table-td space-x-1">
                                <x-noc.status-badge :status="$alert->severity" />
                                <x-noc.status-badge :status="$alert->status" />
                            </td>
                            <td class="noc-table-td">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $alert->title }}</div>
                                <div class="text-[11px] text-slate-500">{{ $alert->message }}</div>
                            </td>
                            <td class="noc-table-td font-mono">{{ $alert->occurrence_count }}×</td>
                            <td class="noc-table-td text-right space-x-2 whitespace-nowrap">
                                @can('alerts.acknowledge')
                                    @if ($alert->status === 'active')
                                        <button wire:click="acknowledge({{ $alert->id }})" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline cursor-pointer">Acknowledge</button>
                                    @endif
                                    @if ($alert->status !== 'resolved')
                                        <button wire:click="resolveAlert({{ $alert->id }})" class="text-[11px] text-emerald-600 dark:text-emerald-400 hover:underline cursor-pointer">Resolve</button>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-noc.empty-state title="No alerts found" message="No alerts match the selected filter." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @elseif ($tab === 'rules')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Rule</th>
                        <th class="noc-table-th">Event Type</th>
                        <th class="noc-table-th">Severity</th>
                        <th class="noc-table-th">Cooldown / Retries</th>
                        <th class="noc-table-th">Recovery Notify</th>
                        <th class="noc-table-th text-right">Enabled</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr>
                            <td class="noc-table-td font-semibold text-slate-900 dark:text-white">{{ $rule->name }}</td>
                            <td class="noc-table-td font-mono text-[11px]">{{ $rule->event_type }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$rule->severity" /></td>
                            <td class="noc-table-td font-mono">{{ $rule->cooldown_minutes }}m / {{ $rule->failure_threshold }} tries</td>
                            <td class="noc-table-td">{{ $rule->notify_on_recovery ? 'Yes' : 'No' }}</td>
                            <td class="noc-table-td text-right">
                                @can('alerts.manage')
                                    <button wire:click="toggleRule({{ $rule->id }})" class="noc-btn-secondary py-1 px-2 text-[11px]">
                                        {{ $rule->is_enabled ? 'Enabled' : 'Disabled' }}
                                    </button>
                                @else
                                    <x-noc.status-badge :status="$rule->is_enabled ? 'connected' : 'offline'" :label="$rule->is_enabled ? 'ON' : 'OFF'" />
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($tab === 'telegram')
        <div class="noc-card p-5 max-w-2xl space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Telegram Bot API Configuration</h3>
                    <p class="text-xs text-slate-500">Bot token is encrypted at rest and never rendered back in the browser.</p>
                </div>
                <x-noc.status-badge :status="$telegramEnabled ? 'connected' : 'offline'" :label="$telegramEnabled ? 'ENABLED' : 'DISABLED'" />
            </div>

            <form wire:submit="saveTelegramConfig" class="space-y-3">
                <label class="inline-flex items-center gap-2 text-xs font-medium">
                    <input type="checkbox" wire:model="telegramEnabled" class="rounded"> Enable Telegram Notifications
                </label>
                <div>
                    <label class="block text-xs font-medium mb-1">Bot Token (leave blank to retain saved token)</label>
                    <input type="password" wire:model="telegramBotToken" class="noc-input font-mono" placeholder="123456789:AAH...">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Chat / Group ID</label>
                        <input type="text" wire:model="telegramChatId" class="noc-input font-mono" placeholder="-1001234567890">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Minimum Severity</label>
                        <select wire:model="telegramMinSeverity" class="noc-input">
                            <option value="info">Info &amp; Above</option>
                            <option value="warning">Warning &amp; Critical</option>
                            <option value="critical">Critical Only</option>
                        </select>
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-xs">
                    <input type="checkbox" wire:model="telegramNotifyRecovery" class="rounded"> Send recovery notifications when alerts clear
                </label>
                @can('alerts.manage')
                    <div class="flex items-center gap-2 pt-2">
                        <button type="submit" class="noc-btn-primary">Save Telegram Settings</button>
                        <button type="button" wire:click="sendTestTelegram" class="noc-btn-secondary">Send Test Notification</button>
                    </div>
                @endcan
            </form>
        </div>
    @elseif ($tab === 'logs')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Sent (WIB)</th>
                        <th class="noc-table-th">Event</th>
                        <th class="noc-table-th">Recipient</th>
                        <th class="noc-table-th">Status</th>
                        <th class="noc-table-th">Error / Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($notificationLogs as $log)
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($log->sent_at, 'd M H:i:s') }}</td>
                            <td class="noc-table-td font-mono">{{ $log->event_type }}</td>
                            <td class="noc-table-td font-mono">{{ $log->recipient }}</td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$log->status" /></td>
                            <td class="noc-table-td text-[11px] max-w-md truncate">{{ $log->error_message ?: 'Delivered' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-noc.empty-state title="No notification deliveries" message="Notification delivery history will appear here after alerts or tests are sent." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
