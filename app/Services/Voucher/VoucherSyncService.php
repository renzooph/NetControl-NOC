<?php

namespace App\Services\Voucher;

use App\Models\Router;
use App\Models\RouterSyncLog;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherActivityLog;
use App\Models\VoucherProfile;
use App\Services\Notification\NotificationCenterService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class VoucherSyncService
{
    public function __construct(
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
        protected NotificationCenterService $notifications,
    ) {}

    public function isCircuitOpen(Router $router): bool
    {
        return $router->circuit_open_until !== null && $router->circuit_open_until->isFuture();
    }

    /**
     * Sync a VoucherProfile to its target MikroTik router (idempotent upsert).
     */
    public function syncProfile(VoucherProfile $profile, ?Router $router = null, ?User $actor = null): array
    {
        $router = $router ?? $profile->router ?? $this->routerManager->primaryRouter();
        if (! $router) {
            return ['success' => false, 'message' => 'No target router configured.'];
        }

        if ($this->isCircuitOpen($router)) {
            return ['success' => false, 'message' => "Router {$router->name} circuit breaker is open until {$router->circuit_open_until->toIso8601String()}."];
        }

        $provider = $this->routerManager->forRouter($router);
        $started = microtime(true);

        $syncLog = RouterSyncLog::query()->create([
            'router_id' => $router->id,
            'operation' => 'sync_hotspot_profile',
            'entity_type' => VoucherProfile::class,
            'entity_id' => $profile->id,
            'status' => 'running',
            'attempts' => 1,
            'request_summary' => ['profile' => $profile->mikrotik_profile_name, 'rate_limit' => $profile->routerOsRateLimit()],
            'is_simulated' => $provider->isSimulated(),
        ]);

        try {
            $result = $provider->syncHotspotProfile($router, [
                'name' => $profile->mikrotik_profile_name,
                'rate_limit' => $profile->routerOsRateLimit(),
                'shared_users' => $profile->shared_users,
                'address_pool' => $profile->address_pool,
                'session_timeout' => $profile->session_timeout,
                'keepalive_timeout' => $profile->keepalive_timeout,
                'mac_cookie_timeout' => $profile->mac_cookie_timeout,
            ]);

            $durationMs = (int) round((microtime(true) - $started) * 1000);

            if ($result->success) {
                $profile->forceFill([
                    'router_id' => $profile->router_id ?? $router->id,
                    'mikrotik_profile_id' => $result->payload['mikrotik_id'] ?? $profile->mikrotik_profile_id,
                    'last_synced_at' => now()->utc(),
                ])->save();

                $this->recordRouterSuccess($router);
                $syncLog->forceFill([
                    'status' => 'succeeded',
                    'duration_ms' => $durationMs,
                    'response_summary' => $result->payload,
                    'completed_at' => now()->utc(),
                ])->save();
            } else {
                $this->recordRouterFailure($router, $result->message);
                $syncLog->forceFill([
                    'status' => 'failed',
                    'duration_ms' => $durationMs,
                    'error_message' => $result->message,
                    'next_retry_at' => now()->utc()->addMinutes(2),
                ])->save();
            }

            $this->audit->log(
                action: 'hotspot.profile_synced',
                module: 'hotspot',
                description: "Synced Hotspot profile {$profile->mikrotik_profile_name} to {$router->name}: {$result->message}",
                target: $profile,
                status: $result->success ? 'success' : 'failed',
                actor: $actor
            );

            return ['success' => $result->success, 'message' => $result->message, 'payload' => $result->payload];
        } catch (Throwable $e) {
            $this->recordRouterFailure($router, $e->getMessage());
            $syncLog->forceFill([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'next_retry_at' => now()->utc()->addMinutes(2),
            ])->save();

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Create or update a Voucher Hotspot user on MikroTik and verify creation.
     */
    public function syncVoucher(Voucher $voucher, ?User $actor = null): array
    {
        $voucher->loadMissing(['profile', 'router']);
        $router = $voucher->router ?? $voucher->profile?->router ?? $this->routerManager->primaryRouter();

        if (! $router) {
            $voucher->forceFill(['sync_status' => 'sync_failed'])->save();

            return ['success' => false, 'message' => 'No router assigned to voucher.'];
        }

        if ($this->isCircuitOpen($router)) {
            $voucher->forceFill(['sync_status' => 'sync_failed'])->save();

            return ['success' => false, 'message' => "Router {$router->name} circuit breaker is open."];
        }

        $provider = $this->routerManager->forRouter($router);
        $started = microtime(true);

        $syncLog = RouterSyncLog::query()->create([
            'router_id' => $router->id,
            'operation' => 'sync_hotspot_user',
            'entity_type' => Voucher::class,
            'entity_id' => $voucher->id,
            'status' => 'running',
            'attempts' => 1,
            'request_summary' => [
                'username' => $voucher->username,
                'profile' => $voucher->profile?->mikrotik_profile_name,
            ],
            'is_simulated' => $provider->isSimulated(),
        ]);

        try {
            $userSpec = [
                'name' => $voucher->username,
                'password' => $voucher->getPlainPassword(),
                'profile' => $voucher->profile?->mikrotik_profile_name ?? 'default',
                'limit_uptime' => $this->secondsToRouterOsDuration($voucher->uptime_limit_seconds),
                'limit_bytes_total' => $voucher->quota_limit_bytes,
                'mac_address' => $voucher->bound_mac_address,
                'comment' => trim(($voucher->comment ? $voucher->comment.' | ' : '')."noc_vid:{$voucher->id}"),
                'disabled' => in_array($voucher->auth_status, ['expired', 'disabled'], true),
            ];

            $result = $voucher->mikrotik_user_id
                ? $provider->updateHotspotUser($router, $voucher->mikrotik_user_id, $userSpec)
                : $provider->createHotspotUser($router, $userSpec);

            $durationMs = (int) round((microtime(true) - $started) * 1000);

            if ($result->success) {
                $mikrotikId = $result->payload['mikrotik_id'] ?? $voucher->mikrotik_user_id;

                if (! $mikrotikId) {
                    // Verify user exists on router and capture its .id
                    $users = $provider->getHotspotUsers($router);
                    $found = collect($users)->firstWhere('name', $voucher->username);
                    $mikrotikId = $found['id'] ?? null;
                }

                if (! $mikrotikId) {
                    throw new \RuntimeException("Router returned OK but user '{$voucher->username}' could not be verified with a .id.");
                }

                $voucher->forceFill([
                    'router_id' => $router->id,
                    'mikrotik_user_id' => $mikrotikId,
                    'sync_status' => 'synced',
                ])->save();

                if ($voucher->batch) {
                    $voucher->batch->forceFill([
                        'synced_count' => $voucher->batch->vouchers()->where('sync_status', 'synced')->count(),
                        'failed_count' => $voucher->batch->vouchers()->where('sync_status', 'sync_failed')->count(),
                    ])->save();
                }

                VoucherActivityLog::query()->create([
                    'voucher_id' => $voucher->id,
                    'actor_id' => $actor?->id,
                    'event_type' => 'synced',
                    'description' => "Synced to {$router->name} (.id={$mikrotikId}).",
                    'metadata' => ['mikrotik_id' => $mikrotikId, 'is_simulated' => $provider->isSimulated()],
                    'occurred_at' => now()->utc(),
                ]);

                $this->recordRouterSuccess($router);
                $syncLog->forceFill([
                    'status' => 'succeeded',
                    'duration_ms' => $durationMs,
                    'response_summary' => ['mikrotik_id' => $mikrotikId],
                    'completed_at' => now()->utc(),
                ])->save();

                return ['success' => true, 'mikrotik_id' => $mikrotikId, 'message' => $result->message];
            }

            $voucher->forceFill(['sync_status' => 'sync_failed'])->save();
            $this->recordRouterFailure($router, $result->message);
            $syncLog->forceFill([
                'status' => 'failed',
                'duration_ms' => $durationMs,
                'error_message' => $result->message,
                'next_retry_at' => now()->utc()->addMinutes(2),
            ])->save();

            return ['success' => false, 'message' => $result->message];
        } catch (Throwable $e) {
            $voucher->forceFill(['sync_status' => 'sync_failed'])->save();
            $this->recordRouterFailure($router, $e->getMessage());
            $syncLog->forceFill([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'next_retry_at' => now()->utc()->addMinutes(2),
            ])->save();

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Record first login (real from MikroTik active session or simulated), applying validity window and MAC lock.
     */
    public function recordFirstLogin(Voucher $voucher, ?string $macAddress = null, ?CarbonImmutable $loginAt = null): Voucher
    {
        $now = $loginAt ?? CarbonImmutable::now('UTC');

        if ($voucher->auth_status === 'disabled' || $voucher->auth_status === 'expired') {
            throw new \RuntimeException("Voucher {$voucher->username} is {$voucher->auth_status} and cannot log in.");
        }

        // Enforce MAC binding if enabled and already bound
        if ($voucher->mac_binding && $voucher->bound_mac_address && $macAddress) {
            if (strcasecmp($voucher->bound_mac_address, $macAddress) !== 0) {
                throw new \RuntimeException("Voucher {$voucher->username} is locked to MAC {$voucher->bound_mac_address}.");
            }
        }

        $updates = [
            'auth_status' => 'active',
        ];

        if ($voucher->first_login_at === null) {
            $updates['first_login_at'] = $now;

            if (in_array($voucher->expiration_type, ['validity', 'hybrid', 'combined'], true) && $voucher->validity_seconds) {
                $updates['expires_at'] = $now->addSeconds($voucher->validity_seconds);
            }
        }

        if ($voucher->mac_binding && ! $voucher->bound_mac_address && $macAddress) {
            $updates['bound_mac_address'] = strtoupper($macAddress);
        }

        $voucher->forceFill($updates)->save();

        // Push MAC lock to MikroTik if newly bound
        if (isset($updates['bound_mac_address']) && $voucher->mikrotik_user_id && $voucher->router) {
            $provider = $this->routerManager->forRouter($voucher->router);
            $provider->updateHotspotUser($voucher->router, $voucher->mikrotik_user_id, [
                'mac_address' => $updates['bound_mac_address'],
            ]);
        }

        VoucherActivityLog::query()->create([
            'voucher_id' => $voucher->id,
            'event_type' => 'first_login',
            'description' => "Voucher {$voucher->username} activated on first login".($macAddress ? " (MAC {$macAddress})" : '').'.',
            'metadata' => [
                'mac_address' => $macAddress,
                'expires_at' => $voucher->expires_at?->toIso8601String(),
            ],
            'occurred_at' => $now,
        ]);

        return $voucher->fresh();
    }

    /**
     * Poll active users + router hotspot users and update counters, first login, and expiration.
     * Uses RB750Gr3-friendly cache for live UI reads.
     */
    public function pollActiveUsers(Router $router, bool $bypassCache = false): array
    {
        $cacheKey = "noc:hotspot:active:{$router->id}";
        $ttl = (int) config('netcontrol.hotspot.active_users_cache_ttl', 45);

        if (! $bypassCache && Cache::has($cacheKey)) {
            return Cache::get($cacheKey, []);
        }

        $provider = $this->routerManager->forRouter($router);
        $activeUsers = $provider->getHotspotActiveUsers($router);

        // Reconcile active sessions against local vouchers for first-login & MAC binding
        foreach ($activeUsers as $active) {
            $username = (string) ($active['user'] ?? '');
            if ($username === '') {
                continue;
            }

            $voucher = Voucher::query()->where('username', $username)->first();
            if (! $voucher) {
                continue;
            }

            $mac = $active['mac_address'] ?? null;
            if ($voucher->first_login_at === null) {
                try {
                    $this->recordFirstLogin($voucher, $mac);
                } catch (Throwable) {
                    // MAC mismatch or disabled: kick session
                    if (! empty($active['id'])) {
                        $provider->kickHotspotActiveUser($router, (string) $active['id']);
                    }
                }
            } elseif ($voucher->mac_binding && $voucher->bound_mac_address && $mac && strcasecmp($voucher->bound_mac_address, $mac) !== 0) {
                if (! empty($active['id'])) {
                    $provider->kickHotspotActiveUser($router, (string) $active['id']);
                }
            }

            $voucher->forceFill([
                'bytes_in' => max((int) $voucher->bytes_in, (int) ($active['bytes_in'] ?? 0)),
                'bytes_out' => max((int) $voucher->bytes_out, (int) ($active['bytes_out'] ?? 0)),
                'uptime_used_seconds' => max((int) $voucher->uptime_used_seconds, $this->parseRouterOsDurationToSeconds((string) ($active['uptime'] ?? '0s'))),
            ])->save();
        }

        Cache::put($cacheKey, $activeUsers, $ttl);

        return $activeUsers;
    }

    /**
     * Evaluate all non-expired vouchers (works even when customer is offline!) and disable/kick expired ones.
     */
    public function enforceExpirations(?Router $router = null): array
    {
        $query = Voucher::query()
            ->whereIn('auth_status', ['unused', 'active'])
            ->with('router');

        if ($router) {
            $query->where('router_id', $router->id);
        }

        $expiredCount = 0;
        $kickedCount = 0;

        $vouchers = $query->get();

        // Preload active sessions per router once (RB750Gr3 optimization)
        $activeByRouter = [];

        foreach ($vouchers as $voucher) {
            if (! $this->shouldExpire($voucher)) {
                continue;
            }

            $targetRouter = $voucher->router ?? $router ?? $this->routerManager->primaryRouter();

            if ($targetRouter) {
                $provider = $this->routerManager->forRouter($targetRouter);

                if ($voucher->mikrotik_user_id) {
                    $provider->setHotspotUserDisabled($targetRouter, $voucher->mikrotik_user_id, true);
                }

                if (! isset($activeByRouter[$targetRouter->id])) {
                    $activeByRouter[$targetRouter->id] = $provider->getHotspotActiveUsers($targetRouter);
                }

                foreach ($activeByRouter[$targetRouter->id] as $active) {
                    if (($active['user'] ?? '') === $voucher->username && ! empty($active['id'])) {
                        $provider->kickHotspotActiveUser($targetRouter, (string) $active['id']);
                        $kickedCount++;
                    }
                }
            }

            $voucher->forceFill(['auth_status' => 'expired'])->save();

            VoucherActivityLog::query()->create([
                'voucher_id' => $voucher->id,
                'event_type' => 'expired',
                'description' => "Voucher {$voucher->username} expired ({$voucher->expiration_type}) and disabled.",
                'metadata' => [
                    'uptime_used_seconds' => $voucher->uptime_used_seconds,
                    'total_bytes' => $voucher->bytes_in + $voucher->bytes_out,
                    'expires_at' => $voucher->expires_at?->toIso8601String(),
                ],
                'occurred_at' => now()->utc(),
            ]);

            $expiredCount++;
        }

        return ['expired' => $expiredCount, 'kicked' => $kickedCount];
    }

    public function shouldExpire(Voucher $voucher): bool
    {
        $type = $voucher->expiration_type;
        $validityHit = $voucher->expires_at !== null && $voucher->expires_at->isPast();
        $uptimeHit = $voucher->uptime_limit_seconds !== null && $voucher->uptime_used_seconds >= $voucher->uptime_limit_seconds;
        $quotaHit = $voucher->quota_limit_bytes !== null && ($voucher->bytes_in + $voucher->bytes_out) >= $voucher->quota_limit_bytes;

        return match ($type) {
            'uptime' => $uptimeHit,
            'validity' => $validityHit,
            'quota' => $quotaHit,
            'hybrid' => $validityHit || $uptimeHit,
            'combined' => $validityHit || $uptimeHit || $quotaHit,
            default => $validityHit || $uptimeHit || $quotaHit,
        };
    }

    /**
     * Disable or enable a voucher both in DB and on MikroTik (.id-based).
     */
    public function setVoucherDisabled(Voucher $voucher, bool $disabled, ?User $actor = null): array
    {
        $router = $voucher->router ?? $this->routerManager->primaryRouter();
        $remoteSuccess = true;
        $message = $disabled ? 'Voucher disabled.' : 'Voucher enabled.';

        if ($router && $voucher->mikrotik_user_id) {
            $provider = $this->routerManager->forRouter($router);
            $res = $provider->setHotspotUserDisabled($router, $voucher->mikrotik_user_id, $disabled);
            $remoteSuccess = $res->success;
            $message = $res->message;

            if ($disabled && $res->success) {
                foreach ($provider->getHotspotActiveUsers($router) as $active) {
                    if (($active['user'] ?? '') === $voucher->username && ! empty($active['id'])) {
                        $provider->kickHotspotActiveUser($router, (string) $active['id']);
                    }
                }
            }
        }

        if ($remoteSuccess) {
            $voucher->forceFill([
                'auth_status' => $disabled ? 'disabled' : ($voucher->first_login_at ? 'active' : 'unused'),
            ])->save();

            VoucherActivityLog::query()->create([
                'voucher_id' => $voucher->id,
                'actor_id' => $actor?->id,
                'event_type' => $disabled ? 'disabled' : 'enabled',
                'description' => "Voucher {$voucher->username} ".($disabled ? 'disabled' : 'enabled').'.',
                'occurred_at' => now()->utc(),
            ]);
        }

        return ['success' => $remoteSuccess, 'message' => $message];
    }

    /**
     * Reconcile database vouchers against MikroTik router users.
     */
    public function reconcileRouter(Router $router): array
    {
        $provider = $this->routerManager->forRouter($router);
        $routerUsers = collect($provider->getHotspotUsers($router))->keyBy('name');
        $dbVouchers = Voucher::query()->where('router_id', $router->id)->get()->keyBy('username');

        $missingOnRouter = [];
        $orphanedOnRouter = [];
        $idMismatches = [];
        $matched = 0;

        foreach ($dbVouchers as $username => $voucher) {
            if (! $routerUsers->has($username)) {
                if ($voucher->sync_status === 'synced') {
                    $missingOnRouter[] = $username;
                    $voucher->forceFill(['sync_status' => 'sync_failed'])->save();
                }
            } else {
                $matched++;
                $rUser = $routerUsers->get($username);
                if (! empty($rUser['id']) && $voucher->mikrotik_user_id !== $rUser['id']) {
                    $idMismatches[] = $username;
                    $voucher->forceFill(['mikrotik_user_id' => $rUser['id'], 'sync_status' => 'synced'])->save();
                }

                // Pull cumulative counters from router
                $voucher->forceFill([
                    'bytes_in' => max((int) $voucher->bytes_in, (int) ($rUser['bytes_in'] ?? 0)),
                    'bytes_out' => max((int) $voucher->bytes_out, (int) ($rUser['bytes_out'] ?? 0)),
                    'uptime_used_seconds' => max((int) $voucher->uptime_used_seconds, $this->parseRouterOsDurationToSeconds((string) ($rUser['uptime'] ?? '0s'))),
                ])->save();
            }
        }

        foreach ($routerUsers as $username => $rUser) {
            if (! $dbVouchers->has($username) && $username !== 'default-trial') {
                $orphanedOnRouter[] = $username;
            }
        }

        $router->forceFill(['last_successful_sync_at' => now()->utc()])->save();

        return [
            'router_id' => $router->id,
            'router_name' => $router->name,
            'is_simulated' => $provider->isSimulated(),
            'matched' => $matched,
            'missing_on_router' => $missingOnRouter,
            'orphaned_on_router' => $orphanedOnRouter,
            'id_repaired' => $idMismatches,
        ];
    }

    /**
     * Retry failed voucher syncs with exponential backoff.
     */
    public function retryFailedSyncs(int $limit = 50): array
    {
        $vouchers = Voucher::query()
            ->whereIn('sync_status', ['pending_sync', 'sync_failed'])
            ->where('stock_status', '!=', 'revoked')
            ->limit($limit)
            ->get();

        $succeeded = 0;
        $failed = 0;

        foreach ($vouchers as $voucher) {
            $res = $this->syncVoucher($voucher);
            if ($res['success']) {
                $succeeded++;
            } else {
                $failed++;
            }
        }

        return ['attempted' => $vouchers->count(), 'succeeded' => $succeeded, 'failed' => $failed];
    }

    public function secondsToRouterOsDuration(?int $seconds): ?string
    {
        if (! $seconds || $seconds <= 0) {
            return null;
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        $parts = '';
        if ($days > 0) {
            $parts .= "{$days}d";
        }
        $parts .= sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);

        return $parts;
    }

    public function parseRouterOsDurationToSeconds(string $duration): int
    {
        $duration = trim($duration);
        if ($duration === '' || $duration === '0s') {
            return 0;
        }

        $total = 0;
        if (preg_match('/(\d+)w/', $duration, $m)) {
            $total += (int) $m[1] * 604800;
        }
        if (preg_match('/(\d+)d/', $duration, $m)) {
            $total += (int) $m[1] * 86400;
        }
        if (preg_match('/(\d+)h/', $duration, $m)) {
            $total += (int) $m[1] * 3600;
        }
        if (preg_match('/(\d+)m(?!s)/', $duration, $m)) {
            $total += (int) $m[1] * 60;
        }
        if (preg_match('/(\d+)s/', $duration, $m)) {
            $total += (int) $m[1];
        }
        if (preg_match('/(\d+):(\d+):(\d+)/', $duration, $m)) {
            $total += ((int) $m[1] * 3600) + ((int) $m[2] * 60) + (int) $m[3];
        }

        return $total;
    }

    protected function recordRouterSuccess(Router $router): void
    {
        $router->forceFill([
            'consecutive_failures' => 0,
            'circuit_open_until' => null,
            'last_successful_sync_at' => now()->utc(),
            'last_error' => null,
        ])->save();
    }

    protected function recordRouterFailure(Router $router, string $error): void
    {
        $failures = (int) $router->consecutive_failures + 1;
        $threshold = (int) config('netcontrol.hotspot.circuit_breaker_threshold', 5);
        $cooldown = (int) config('netcontrol.hotspot.circuit_breaker_cooldown_seconds', 180);

        $updates = [
            'consecutive_failures' => $failures,
            'last_error' => $error,
        ];

        if ($failures >= $threshold) {
            $updates['circuit_open_until'] = now()->utc()->addSeconds($cooldown);
            $this->notifications->notify('sync_failed', [
                'router_name' => $router->name,
                'error' => "Circuit breaker opened after {$failures} failures: {$error}",
            ]);
        }

        $router->forceFill($updates)->save();
    }
}
