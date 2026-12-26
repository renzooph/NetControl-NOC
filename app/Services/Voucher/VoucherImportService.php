<?php

namespace App\Services\Voucher;

use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherActivityLog;
use App\Models\VoucherImport;
use App\Models\VoucherProfile;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;

class VoucherImportService
{
    public function __construct(
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
    ) {}

    /**
     * Parse CSV content and return headers + sample rows for mapping preview.
     *
     * @return array{headers: array<int, string>, sample: array<int, array<int, string>>, total_rows: int}
     */
    public function previewCsv(string $csvContent): array
    {
        $rows = $this->parseRows($csvContent);
        if (empty($rows)) {
            return ['headers' => [], 'sample' => [], 'total_rows' => 0];
        }

        $headers = array_map(fn ($h) => trim((string) $h), array_shift($rows));

        return [
            'headers' => $headers,
            'sample' => array_slice($rows, 0, 10),
            'total_rows' => count($rows),
        ];
    }

    /**
     * Import vouchers from Mikhmon/generic CSV with column mapping, duplicate detection, and error reporting.
     * Never deletes existing router or database data.
     *
     * @param  array<string, int|null>  $columnMap  e.g. ['username' => 0, 'password' => 1, 'profile' => 2, 'comment' => 3, 'status' => 4]
     */
    public function importCsv(
        string $csvContent,
        string $filename,
        array $columnMap,
        ?VoucherProfile $fallbackProfile = null,
        ?Router $router = null,
        ?User $actor = null
    ): VoucherImport {
        $rows = $this->parseRows($csvContent);
        if (! empty($rows)) {
            array_shift($rows); // remove header row
        }

        $router = $router ?? $this->routerManager->primaryRouter();
        $isSimulated = $this->routerManager->isSimulationActive($router);

        $profilesByName = VoucherProfile::query()->get()->keyBy(fn (VoucherProfile $p) => strtolower($p->mikrotik_profile_name));
        $profilesByCode = VoucherProfile::query()->get()->keyBy(fn (VoucherProfile $p) => strtolower($p->code));

        $imported = 0;
        $duplicates = 0;
        $failed = 0;
        $errors = [];

        foreach ($rows as $index => $cols) {
            $lineNo = $index + 2;
            $username = trim((string) ($cols[$columnMap['username'] ?? 0] ?? ''));
            $password = isset($columnMap['password']) && $columnMap['password'] !== null
                ? trim((string) ($cols[$columnMap['password']] ?? ''))
                : $username;
            $profileKey = isset($columnMap['profile']) && $columnMap['profile'] !== null
                ? strtolower(trim((string) ($cols[$columnMap['profile']] ?? '')))
                : '';
            $comment = isset($columnMap['comment']) && $columnMap['comment'] !== null
                ? trim((string) ($cols[$columnMap['comment']] ?? ''))
                : 'mikhmon-import';
            $statusRaw = isset($columnMap['status']) && $columnMap['status'] !== null
                ? strtolower(trim((string) ($cols[$columnMap['status']] ?? '')))
                : 'available';

            if ($username === '' || strlen($username) > 64) {
                $failed++;
                $errors[] = "Row {$lineNo}: Invalid or empty username.";

                continue;
            }

            if ($password === '') {
                $password = $username;
            }

            if (Voucher::withTrashed()->where('username', $username)->exists()) {
                $duplicates++;

                continue;
            }

            $profile = $profilesByName->get($profileKey)
                ?? $profilesByCode->get($profileKey)
                ?? $fallbackProfile;

            if (! $profile) {
                $failed++;
                $errors[] = "Row {$lineNo} ({$username}): Profile '{$profileKey}' not found and no fallback profile selected.";

                continue;
            }

            $stockStatus = in_array($statusRaw, ['sold', 'terjual'], true) ? 'sold' : 'available';
            $authStatus = in_array($statusRaw, ['expired', 'disabled'], true) ? $statusRaw : 'unused';

            $voucher = new Voucher([
                'voucher_profile_id' => $profile->id,
                'router_id' => $router?->id,
                'username' => $username,
                'stock_status' => $stockStatus,
                'sync_status' => 'generated',
                'auth_status' => $authStatus,
                'price_idr' => $profile->price_idr,
                'reseller_price_idr' => $profile->reseller_price_idr,
                'cost_price_idr' => $profile->cost_price_idr,
                'expiration_type' => $profile->expiration_type,
                'uptime_limit_seconds' => $profile->uptime_limit_seconds,
                'validity_seconds' => $profile->validity_seconds,
                'quota_limit_bytes' => $profile->quota_limit_bytes,
                'mac_binding' => $profile->mac_binding,
                'comment' => substr($comment, 0, 200),
                'is_simulated' => $isSimulated,
            ]);
            $voucher->setPlainPassword($password);
            $voucher->save();

            VoucherActivityLog::query()->create([
                'voucher_id' => $voucher->id,
                'actor_id' => $actor?->id,
                'event_type' => 'imported',
                'description' => "Imported from CSV {$filename}.",
                'occurred_at' => now()->utc(),
            ]);

            $imported++;
        }

        $importRecord = VoucherImport::query()->create([
            'router_id' => $router?->id,
            'uploaded_by' => $actor?->id,
            'filename' => substr($filename, 0, 180),
            'source_format' => 'mikhmon_csv',
            'total_rows' => count($rows),
            'imported_rows' => $imported,
            'duplicate_rows' => $duplicates,
            'failed_rows' => $failed,
            'error_report' => array_slice($errors, 0, 100),
            'status' => $failed > 0 && $imported === 0 ? 'failed' : 'completed',
        ]);

        $this->audit->log(
            action: 'voucher.imported',
            module: 'hotspot',
            description: "Imported {$imported} vouchers from {$filename} ({$duplicates} duplicates, {$failed} failed).",
            target: $importRecord,
            actor: $actor
        );

        return $importRecord;
    }

    /** @return array<int, array<int, string>> */
    protected function parseRows(string $csvContent): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent)) ?: [];
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = str_getcsv($line);
        }

        return $rows;
    }
}
