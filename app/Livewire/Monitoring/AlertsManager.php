<?php

namespace App\Livewire\Monitoring;

use App\Domain\Alerts\AlertEvaluationService;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\NotificationChannel;
use App\Models\NotificationLog;
use App\Services\Notification\TelegramNotificationService;
use App\Services\Security\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Alerts & Telegram Notifications')]
class AlertsManager extends Component
{
    public string $tab = 'alerts'; // alerts | rules | telegram | logs

    public string $statusFilter = 'all';

    // Telegram configuration
    public bool $telegramEnabled = false;

    public string $telegramBotToken = '';

    public string $telegramChatId = '';

    public string $telegramMinSeverity = 'warning';

    public bool $telegramNotifyRecovery = true;

    public function mount(): void
    {
        $channel = NotificationChannel::query()->where('type', 'telegram')->first();
        if ($channel) {
            $cfg = $channel->getConfig();
            $this->telegramEnabled = $channel->is_enabled;
            $this->telegramChatId = (string) ($cfg['chat_id'] ?? '');
            $this->telegramMinSeverity = $channel->min_severity;
            $this->telegramNotifyRecovery = $channel->notify_on_recovery;
        }
    }

    public function acknowledge(int $alertId, AlertEvaluationService $alerts, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('alerts.acknowledge'), 403);
        $alert = Alert::query()->findOrFail($alertId);
        $alerts->acknowledge($alert, auth()->user());
        $audit->log('alert.acknowledged', 'alerts', "Acknowledged alert [{$alert->title}].", $alert);
        $this->dispatch('noc-toast', message: 'Alert acknowledged.', type: 'success');
    }

    public function resolveAlert(int $alertId, AlertEvaluationService $alerts, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('alerts.acknowledge'), 403);
        $alert = Alert::query()->findOrFail($alertId);
        $alerts->resolve($alert->dedup_key, 'Manually resolved by '.auth()->user()->name);
        $audit->log('alert.resolved', 'alerts', "Resolved alert [{$alert->title}].", $alert);
        $this->dispatch('noc-toast', message: 'Alert marked resolved (recovery notification triggered if enabled).', type: 'success');
    }

    public function toggleRule(int $ruleId, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('alerts.manage'), 403);
        $rule = AlertRule::query()->findOrFail($ruleId);
        $rule->update(['is_enabled' => ! $rule->is_enabled]);
        $audit->log('alert_rule.toggled', 'alerts', "Set alert rule [{$rule->name}] enabled=".($rule->is_enabled ? 'true' : 'false').'.', $rule);
        $this->dispatch('noc-toast', message: "Alert rule [{$rule->name}] updated.", type: 'info');
    }

    public function saveTelegramConfig(AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('alerts.manage'), 403);
        $this->validate([
            'telegramEnabled' => ['boolean'],
            'telegramBotToken' => ['nullable', 'string', 'max:255'],
            'telegramChatId' => ['nullable', 'string', 'max:100'],
            'telegramMinSeverity' => ['required', 'in:info,warning,critical'],
            'telegramNotifyRecovery' => ['boolean'],
        ]);

        $channel = NotificationChannel::query()->firstOrCreate(
            ['type' => 'telegram'],
            ['name' => 'Primary NOC Telegram Bot']
        );

        $existingCfg = $channel->getConfig();
        $newCfg = [
            'bot_token' => $this->telegramBotToken !== '' ? $this->telegramBotToken : ($existingCfg['bot_token'] ?? ''),
            'chat_id' => $this->telegramChatId,
        ];

        $channel->setConfig($newCfg);
        $channel->fill([
            'is_enabled' => $this->telegramEnabled,
            'min_severity' => $this->telegramMinSeverity,
            'notify_on_recovery' => $this->telegramNotifyRecovery,
        ]);
        $channel->save();
        $this->telegramBotToken = '';

        $audit->log('telegram.configured', 'alerts', 'Updated Telegram Bot notification configuration.', $channel);
        $this->dispatch('noc-toast', message: 'Telegram Bot settings saved securely (token encrypted).', type: 'success');
    }

    public function sendTestTelegram(TelegramNotificationService $telegram, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('alerts.manage'), 403);
        $channel = NotificationChannel::query()->where('type', 'telegram')->firstOrFail();
        $log = $telegram->sendTestNotification($channel);
        $audit->log('telegram.test', 'alerts', "Sent Telegram test notification (status={$log->status}).", $channel);

        $this->dispatch(
            'noc-toast',
            message: $log->status === 'sent' ? 'Test Telegram message sent!' : 'Telegram test failed: '.($log->error_message ?? 'Unknown error'),
            type: $log->status === 'sent' ? 'success' : 'error'
        );
    }

    public function render()
    {
        $alerts = Alert::query()
            ->with(['acknowledger', 'router'])
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->latest('triggered_at')
            ->limit(60)
            ->get();

        return view('livewire.monitoring.alerts-manager', [
            'alerts' => $alerts,
            'rules' => AlertRule::query()->orderBy('severity')->orderBy('name')->get(),
            'telegramChannel' => NotificationChannel::query()->where('type', 'telegram')->first(),
            'notificationLogs' => NotificationLog::query()->with('channel')->latest('sent_at')->limit(40)->get(),
        ]);
    }
}
