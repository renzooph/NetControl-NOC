<?php

namespace App\Domain\Alerts;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\NetworkEvent;
use App\Models\Router;
use App\Models\User;
use App\Services\Notification\TelegramNotificationService;

class AlertEvaluationService
{
    public function __construct(protected TelegramNotificationService $telegram) {}

    /**
     * Trigger or deduplicate an alert with cooldown enforcement.
     */
    public function trigger(
        string $eventType,
        string $dedupKey,
        string $title,
        string $message,
        string $severity = 'warning',
        ?Router $router = null,
        ?int $clientId = null,
        array $context = [],
        bool $isSimulated = true
    ): Alert {
        $rule = AlertRule::query()->where('event_type', $eventType)->first();
        $cooldownMinutes = $rule?->cooldown_minutes ?? (int) config('netcontrol.alerts.default_cooldown_minutes', 15);
        $effectiveSeverity = $rule?->severity ?? $severity;

        $existing = Alert::query()
            ->where('dedup_key', $dedupKey)
            ->whereIn('status', ['active', 'acknowledged'])
            ->latest('triggered_at')
            ->first();

        if ($existing) {
            $existing->increment('occurrence_count');
            $existing->forceFill([
                'message' => $message,
                'context' => $context,
            ])->save();

            // Enforce cooldown: only re-notify if cooldown window elapsed and alert is unacknowledged
            $canNotify = $existing->status === 'active'
                && (! $existing->last_notified_at || $existing->last_notified_at->lte(now()->utc()->subMinutes($cooldownMinutes)));

            if ($canNotify && (! $rule || $rule->is_enabled)) {
                $this->telegram->sendAlert($existing, false);
                $existing->forceFill(['last_notified_at' => now()->utc()])->save();
            }

            return $existing->refresh();
        }

        $alert = Alert::query()->create([
            'alert_rule_id' => $rule?->id,
            'router_id' => $router?->id,
            'client_id' => $clientId,
            'dedup_key' => $dedupKey,
            'event_type' => $eventType,
            'severity' => $effectiveSeverity,
            'status' => 'active',
            'title' => $title,
            'message' => $message,
            'context' => $context,
            'occurrence_count' => 1,
            'is_simulated' => $isSimulated,
            'triggered_at' => now()->utc(),
        ]);

        NetworkEvent::query()->create([
            'router_id' => $router?->id,
            'client_id' => $clientId,
            'event_type' => $eventType,
            'severity' => $effectiveSeverity,
            'category' => $this->categoryForEvent($eventType),
            'title' => $title,
            'description' => $message,
            'context' => $context,
            'is_simulated' => $isSimulated,
            'occurred_at' => now()->utc(),
        ]);

        if (! $rule || $rule->is_enabled) {
            $this->telegram->sendAlert($alert, false);
            $alert->forceFill(['last_notified_at' => now()->utc()])->save();
        }

        return $alert;
    }

    /**
     * Resolve an active alert and send a recovery notification if enabled.
     */
    public function resolve(string $dedupKey, ?string $recoveryNote = null): ?Alert
    {
        $alert = Alert::query()
            ->where('dedup_key', $dedupKey)
            ->whereIn('status', ['active', 'acknowledged'])
            ->latest('triggered_at')
            ->first();

        if (! $alert) {
            return null;
        }

        $alert->forceFill([
            'status' => 'resolved',
            'resolved_at' => now()->utc(),
            'message' => $recoveryNote ? "{$alert->message} | Recovery: {$recoveryNote}" : $alert->message,
        ])->save();

        NetworkEvent::query()->create([
            'router_id' => $alert->router_id,
            'client_id' => $alert->client_id,
            'event_type' => $alert->event_type.'_recovered',
            'severity' => 'info',
            'category' => $this->categoryForEvent($alert->event_type),
            'title' => 'Recovered: '.$alert->title,
            'description' => $recoveryNote ?: 'Condition returned to normal thresholds.',
            'is_simulated' => $alert->is_simulated,
            'occurred_at' => now()->utc(),
        ]);

        $rule = $alert->rule;
        if (! $rule || ($rule->is_enabled && $rule->notify_on_recovery)) {
            $this->telegram->sendAlert($alert, true);
        }

        return $alert;
    }

    public function acknowledge(Alert $alert, User $user): Alert
    {
        $alert->forceFill([
            'status' => 'acknowledged',
            'acknowledged_by' => $user->id,
            'acknowledged_at' => now()->utc(),
        ])->save();

        return $alert->refresh();
    }

    protected function categoryForEvent(string $eventType): string
    {
        return match (true) {
            str_contains($eventType, 'vpn'), str_contains($eventType, 'wireguard') => 'vpn',
            str_contains($eventType, 'router'), str_contains($eventType, 'cpu'), str_contains($eventType, 'ram') => 'router',
            str_contains($eventType, 'bandwidth') => 'bandwidth',
            str_contains($eventType, 'backup') => 'backup',
            str_contains($eventType, 'config') => 'config',
            str_contains($eventType, 'client'), str_contains($eventType, 'device') => 'client',
            default => 'connectivity',
        };
    }
}
