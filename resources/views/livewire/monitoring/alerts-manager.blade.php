@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Alerts &amp; Telegram Notifications</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Deduplicated alerting with cooldown enforcement, acknowledgement workflow, and automatic recovery alerts.</p>
    </div>

    <div class="noc-tabs">
        @foreach (['alerts' => 'Alert History ('.$alerts->count().')', 'rules' => 'Rules ('.$rules->count().')', 'telegram' => 'Telegram Bot', 'logs' => 'Delivery Logs'] as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')" class="noc-tab {{ $tab === $key ? 'noc-tab-active' : 'noc-tab-inactive' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($tab === 'alerts')
        <div class="flex items-center gap-3">
            <select wire:model.live="statusFilter" class="noc-input w-48">
                <option value="all">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="acknowledged">Acknowledged</option>
                <option value="resolved">Resolved</option>
            </select>
        </div>

        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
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
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ Formatters::jakartaTime($alert->triggered_at, 'd M H:i') }}</td>
                                <td class="noc-table-td space-x-1 whitespace-nowrap">
                                    <x-noc.status-badge :status="$alert->severity" />
                                    <x-noc.status-badge :status="$alert->status" />
                                </td>
                                <td class="noc-table-td">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $alert->title }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $alert->message }}</div>
                                </td>
                                <td class="noc-table-td num-mono font-semibold">{{ $alert->occurrence_count }}&times;</td>
                                <td class="noc-table-td text-right whitespace-nowrap">
                                    @can('alerts.acknowledge')
                                        <div class="inline-flex items-center gap-1">
                                            @if ($alert->status === 'active')
                                                <button wire:click="acknowledge({{ $alert->id }})" title="Acknowledge Alert" class="noc-icon-btn">
                                                    <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                                </button>
                                            @endif
                                            @if ($alert->status !== 'resolved')
                                                <button wire:click="resolveAlert({{ $alert->id }})" title="Mark Resolved" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/20 transition cursor-pointer">
                                                    <i data-lucide="check" class="w-3.5 h-3.5"></i> Resolve
                                                </button>
                                            @endif
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-noc.empty-state title="No alerts found" message="No alerts match the selected filter." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($tab === 'rules')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Rule</th>
                            <th class="noc-table-th">Event Type</th>
                            <th class="noc-table-th">Severity</th>
                            <th class="noc-table-th">Cooldown / Retries</th>
                            <th class="noc-table-th">Recovery</th>
                            <th class="noc-table-th text-right">State</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rules as $rule)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-bold text-slate-900 dark:text-white">{{ $rule->name }}</td>
                                <td class="noc-table-td font-mono text-[11px] text-slate-500">{{ $rule->event_type }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$rule->severity" /></td>
                                <td class="noc-table-td num-mono">{{ $rule->cooldown_minutes }}m · {{ $rule->failure_threshold }} tries</td>
                                <td class="noc-table-td">{{ $rule->notify_on_recovery ? 'Enabled' : 'Off' }}</td>
                                <td class="noc-table-td text-right">
                                    @can('alerts.manage')
                                        <button wire:click="toggleRule({{ $rule->id }})" class="noc-btn-secondary py-1.5 px-3 text-[11px]">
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
        </div>
    @elseif ($tab === 'telegram')
        <div class="noc-card p-6 max-w-2xl space-y-5">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-sky-500/12 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                        <i data-lucide="send" class="w-4.5 h-4.5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Telegram Bot API Configuration</h3>
                        <p class="text-xs text-slate-500">Bot token is encrypted at rest and never rendered back to the browser.</p>
                    </div>
                </div>
                <x-noc.status-badge :status="$telegramEnabled ? 'connected' : 'offline'" :label="$telegramEnabled ? 'ENABLED' : 'DISABLED'" />
            </div>

            <form wire:submit="saveTelegramConfig" class="space-y-4">
                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                    <input type="checkbox" wire:model="telegramEnabled" class="rounded"> Enable Telegram Notifications
                </label>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Bot Token (leave blank to retain saved token)</label>
                    <input type="password" wire:model="telegramBotToken" class="noc-input font-mono" placeholder="123456789:AAH...">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Chat / Group ID</label>
                        <input type="text" wire:model="telegramChatId" class="noc-input font-mono" placeholder="-1001234567890">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Minimum Severity</label>
                        <select wire:model="telegramMinSeverity" class="noc-input">
                            <option value="info">Info &amp; Above</option>
                            <option value="warning">Warning &amp; Critical</option>
                            <option value="critical">Critical Only</option>
                        </select>
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                    <input type="checkbox" wire:model="telegramNotifyRecovery" class="rounded"> Send recovery notifications when alerts clear
                </label>
                @can('alerts.manage')
                    <div class="flex items-center gap-2.5 pt-2">
                        <button type="submit" class="noc-btn-primary">Save Settings</button>
                        <button type="button" wire:click="sendTestTelegram" class="noc-btn-secondary">Send Test Notification</button>
                    </div>
                @endcan
            </form>
        </div>
    @elseif ($tab === 'logs')
        <div class="noc-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Sent (WIB)</th>
                            <th class="noc-table-th">Event</th>
                            <th class="noc-table-th">Recipient</th>
                            <th class="noc-table-th">Status</th>
                            <th class="noc-table-th">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($notificationLogs as $log)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ Formatters::jakartaTime($log->sent_at, 'd M H:i:s') }}</td>
                                <td class="noc-table-td font-mono">{{ $log->event_type }}</td>
                                <td class="noc-table-td num-mono">{{ $log->recipient }}</td>
                                <td class="noc-table-td"><x-noc.status-badge :status="$log->status" /></td>
                                <td class="noc-table-td text-[11px] max-w-md truncate text-slate-500">{{ $log->error_message ?: 'Delivered' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-noc.empty-state title="No notification deliveries" message="Notification delivery logs appear here after alerts or tests are sent." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
