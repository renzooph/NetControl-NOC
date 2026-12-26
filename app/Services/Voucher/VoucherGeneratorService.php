<?php

namespace App\Services\Voucher;

use App\Jobs\GenerateVoucherBatchJob;
use App\Jobs\SyncVoucherToRouterJob;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherActivityLog;
use App\Models\VoucherBatch;
use App\Models\VoucherProfile;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class VoucherGeneratorService
{
    public const MAX_BATCH_QUANTITY = 500;

    public const QUEUE_THRESHOLD = 100;

    public function __construct(
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
    ) {}

    /**
     * Generate a non-persisted preview of voucher codes.
     *
     * @return array<int, array{username: string, password: string}>
     */
    public function preview(
        string $prefix = '',
        int $length = 8,
        string $charset = 'alphanumeric',
        string $passwordMode = 'same_as_username',
        int $count = 5
    ): array {
        $this->validateCodeOptions($prefix, $length, $charset, $passwordMode);
        $count = max(1, min(10, $count));
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $username = $this->generateCandidateCode($prefix, $length, $charset);
            $password = $passwordMode === 'random'
                ? $this->generateSecurePassword(max(6, min(10, $length)))
                : $username;
            $items[] = ['username' => $username, 'password' => $password];
        }

        return $items;
    }

    /**
     * Create a voucher batch and generate vouchers (sync for small batches, queued option for large batches).
     *
     * @param  array<string, mixed>  $options
     */
    public function generateBatch(
        VoucherProfile $profile,
        int $quantity,
        array $options = [],
        ?User $actor = null,
        bool $syncToRouter = false,
        bool $forceSyncExecution = false
    ): VoucherBatch {
        if ($quantity < 1 || $quantity > self::MAX_BATCH_QUANTITY) {
            throw new InvalidArgumentException('Batch quantity must be between 1 and '.self::MAX_BATCH_QUANTITY.'.');
        }

        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($options['prefix'] ?? '')) ?? '';
        $codeLength = (int) ($options['code_length'] ?? 8);
        $charset = (string) ($options['charset_type'] ?? 'alphanumeric');
        $passwordMode = (string) ($options['password_mode'] ?? 'same_as_username');
        $comment = isset($options['comment']) ? trim((string) $options['comment']) : null;

        $this->validateCodeOptions($prefix, $codeLength, $charset, $passwordMode);

        $router = isset($options['router_id'])
            ? Router::query()->find($options['router_id'])
            : ($profile->router ?? $this->routerManager->primaryRouter());

        $isSimulated = $this->routerManager->isSimulationActive($router);
        $batchCode = 'BATCH-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));
        $batchName = trim((string) ($options['name'] ?? '')) ?: "{$profile->name} ({$quantity}x) ".now()->timezone('Asia/Jakarta')->format('d M H:i');

        $shouldQueue = ! $forceSyncExecution && $quantity > self::QUEUE_THRESHOLD && config('queue.default') !== 'sync';

        $batch = VoucherBatch::query()->create([
            'voucher_profile_id' => $profile->id,
            'router_id' => $router?->id,
            'created_by' => $actor?->id,
            'batch_code' => $batchCode,
            'name' => $batchName,
            'quantity' => $quantity,
            'generated_count' => 0,
            'synced_count' => 0,
            'failed_count' => 0,
            'prefix' => $prefix,
            'code_length' => $codeLength,
            'charset_type' => $charset,
            'password_mode' => $passwordMode,
            'comment' => $comment,
            'status' => $shouldQueue ? 'queued' : 'processing',
            'is_simulated' => $isSimulated,
        ]);

        if ($shouldQueue) {
            GenerateVoucherBatchJob::dispatch($batch->id, $syncToRouter, $actor?->id);

            return $batch;
        }

        return $this->executeBatchGeneration($batch, $syncToRouter, $actor);
    }

    /**
     * Execute voucher generation for an existing batch record.
     */
    public function executeBatchGeneration(VoucherBatch $batch, bool $syncToRouter = false, ?User $actor = null): VoucherBatch
    {
        $profile = $batch->profile()->firstOrFail();
        $router = $batch->router ?? $this->routerManager->primaryRouter();
        $remaining = max(0, $batch->quantity - $batch->generated_count);

        $batch->forceFill(['status' => 'processing'])->save();

        $createdVouchers = [];

        for ($i = 0; $i < $remaining; $i++) {
            $voucher = $this->createSingleVoucher(
                profile: $profile,
                router: $router,
                batch: $batch,
                prefix: $batch->prefix,
                codeLength: $batch->code_length,
                charset: $batch->charset_type,
                passwordMode: $batch->password_mode,
                comment: $batch->comment ?: "batch:{$batch->batch_code}",
                isSimulated: $batch->is_simulated,
                actor: $actor,
            );
            $createdVouchers[] = $voucher;
        }

        $batch->forceFill([
            'generated_count' => $batch->vouchers()->count(),
            'status' => 'completed',
            'completed_at' => now()->utc(),
        ])->save();

        if ($syncToRouter && $router) {
            foreach ($createdVouchers as $voucher) {
                $voucher->forceFill(['sync_status' => 'pending_sync'])->save();
                SyncVoucherToRouterJob::dispatch($voucher->id);
            }
        }

        $this->audit->log(
            action: 'voucher.batch_generated',
            module: 'hotspot',
            description: "Generated {$batch->generated_count} vouchers for package {$profile->name} ({$batch->batch_code}).",
            target: $batch,
            newValues: [
                'batch_code' => $batch->batch_code,
                'quantity' => $batch->generated_count,
                'profile' => $profile->code,
                'sync_requested' => $syncToRouter,
            ],
            actor: $actor
        );

        return $batch->fresh();
    }

    /**
     * Generate a single guaranteed-unique voucher with collision retry.
     */
    public function createSingleVoucher(
        VoucherProfile $profile,
        ?Router $router = null,
        ?VoucherBatch $batch = null,
        string $prefix = '',
        int $codeLength = 8,
        string $charset = 'alphanumeric',
        string $passwordMode = 'same_as_username',
        ?string $comment = null,
        ?bool $isSimulated = null,
        ?User $actor = null,
        string $stockStatus = 'available'
    ): Voucher {
        $this->validateCodeOptions($prefix, $codeLength, $charset, $passwordMode);
        $router = $router ?? $profile->router ?? $this->routerManager->primaryRouter();
        $isSimulated = $isSimulated ?? $this->routerManager->isSimulationActive($router);

        $maxAttempts = 15;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $username = $this->generateCandidateCode($prefix, $codeLength, $charset);
            $plainPassword = $passwordMode === 'random'
                ? $this->generateSecurePassword(max(6, min(10, $codeLength)))
                : $username;

            if (Voucher::withTrashed()->where('username', $username)->exists()) {
                continue;
            }

            try {
                return DB::transaction(function () use (
                    $profile, $router, $batch, $username, $plainPassword, $comment, $isSimulated, $actor, $stockStatus
                ) {
                    $voucher = new Voucher([
                        'voucher_profile_id' => $profile->id,
                        'voucher_batch_id' => $batch?->id,
                        'router_id' => $router?->id,
                        'username' => $username,
                        'stock_status' => $stockStatus,
                        'sync_status' => 'generated',
                        'auth_status' => 'unused',
                        'price_idr' => $profile->price_idr,
                        'reseller_price_idr' => $profile->reseller_price_idr,
                        'cost_price_idr' => $profile->cost_price_idr,
                        'expiration_type' => $profile->expiration_type,
                        'uptime_limit_seconds' => $profile->uptime_limit_seconds,
                        'validity_seconds' => $profile->validity_seconds,
                        'quota_limit_bytes' => $profile->quota_limit_bytes,
                        'mac_binding' => $profile->mac_binding,
                        'comment' => $comment,
                        'is_simulated' => $isSimulated,
                    ]);
                    $voucher->setPlainPassword($plainPassword);
                    $voucher->save();

                    VoucherActivityLog::query()->create([
                        'voucher_id' => $voucher->id,
                        'actor_id' => $actor?->id,
                        'event_type' => 'generated',
                        'description' => "Voucher {$voucher->username} generated for profile {$profile->name}.",
                        'metadata' => ['batch_id' => $batch?->id, 'is_simulated' => $isSimulated],
                        'occurred_at' => now()->utc(),
                    ]);

                    return $voucher;
                });
            } catch (QueryException $e) {
                if ($attempt === $maxAttempts) {
                    throw new RuntimeException('Unable to generate a unique voucher code after repeated collision retries.', 0, $e);
                }
            }
        }

        throw new RuntimeException('Unable to generate a unique voucher code.');
    }

    /**
     * Build CSV string for a voucher batch (authorized admin/cashier export only).
     */
    public function exportBatchCsv(VoucherBatch $batch): string
    {
        $batch->loadMissing(['profile', 'router', 'vouchers']);

        $lines = [];
        $lines[] = implode(',', ['Username', 'Password', 'Profile', 'Price_IDR', 'Stock_Status', 'Sync_Status', 'Auth_Status', 'Router', 'Comment']);

        foreach ($batch->vouchers as $voucher) {
            $fields = [
                $voucher->username,
                $voucher->getPlainPassword(),
                $batch->profile?->name ?? '',
                (string) $voucher->price_idr,
                $voucher->stock_status,
                $voucher->sync_status,
                $voucher->auth_status,
                $batch->router?->name ?? '',
                (string) ($voucher->comment ?? ''),
            ];
            $lines[] = implode(',', array_map(fn (string $v) => '"'.str_replace('"', '""', $v).'"', $fields));
        }

        return implode("\n", $lines)."\n";
    }

    protected function validateCodeOptions(string $prefix, int $length, string $charset, string $passwordMode): void
    {
        if (strlen($prefix) > 12) {
            throw new InvalidArgumentException('Prefix cannot exceed 12 characters.');
        }

        if ($length < 6 || $length > 12) {
            throw new InvalidArgumentException('Code length must be between 6 and 12 characters.');
        }

        if (! in_array($charset, ['numeric', 'lowercase', 'alphanumeric'], true)) {
            throw new InvalidArgumentException('Invalid charset type.');
        }

        if (! in_array($passwordMode, ['same_as_username', 'random'], true)) {
            throw new InvalidArgumentException('Invalid password mode.');
        }
    }

    protected function generateCandidateCode(string $prefix, int $totalLength, string $charset): string
    {
        $alphabet = match ($charset) {
            'numeric' => '0123456789',
            'lowercase' => 'abcdefghjkmnpqrstuvwxyz', // omits ambiguous i, l, o
            default => '23456789abcdefghjkmnpqrstuvwxyz', // unambiguous alphanumeric
        };

        $randomLen = max(4, $totalLength - strlen($prefix));
        $maxIdx = strlen($alphabet) - 1;
        $code = $prefix;

        for ($i = 0; $i < $randomLen; $i++) {
            $code .= $alphabet[random_int(0, $maxIdx)];
        }

        return $code;
    }

    protected function generateSecurePassword(int $length = 8): string
    {
        $alphabet = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $maxIdx = strlen($alphabet) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $alphabet[random_int(0, $maxIdx)];
        }

        return $password;
    }
}
