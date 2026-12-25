<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    public function log(
        string $action,
        string $module,
        string $description,
        ?Model $target = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        string $status = 'success',
        ?User $actor = null
    ): AuditLog {
        $user = $actor ?? Auth::user();
        $request = request();

        return AuditLog::query()->create([
            'user_id' => $user?->id,
            'action' => $action,
            'module' => $module,
            'target_type' => $target ? $target::class : null,
            'target_id' => $target?->getKey(),
            'description' => $description,
            'old_values' => $oldValues ? $this->redactSecrets($oldValues) : null,
            'new_values' => $newValues ? $this->redactSecrets($newValues) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'status' => $status,
            'occurred_at' => now()->utc(),
        ]);
    }

    public function logLogin(
        string $email,
        string $status,
        ?User $user = null,
        ?string $failureReason = null
    ): LoginLog {
        $request = request();

        return LoginLog::query()->create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'status' => $status,
            'failure_reason' => $failureReason,
            'logged_at' => now()->utc(),
        ]);
    }

    protected function redactSecrets(array $data): array
    {
        $sensitiveKeys = [
            'password', 'password_confirmation', 'monitor_password', 'control_password',
            'monitor_password_encrypted', 'control_password_encrypted', 'bot_token',
            'token', 'secret', 'private_key', 'api_key', 'config_encrypted',
        ];

        $redacted = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitiveKeys, true)) {
                $redacted[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redactSecrets($value);
            } else {
                $redacted[$key] = $value;
            }
        }

        return $redacted;
    }
}
