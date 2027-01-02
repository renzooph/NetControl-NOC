<?php

namespace App\Services\Payment\Clients;

use App\Models\PaymentGateway;
use App\Models\SystemSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Official MeldaPay (https://meldapay.com) REST API Client.
 *
 * Security & Reliability:
 * - Credentials stored encrypted in system_settings (with PaymentGateway & .env fallback).
 * - Built-in Rate-Limit Guard (2 req/sec per IP): auto-retries HTTP 200 {"success": false}
 *   up to 2 times with ~1.1s backoff.
 * - Cooldown cache (5s per invoice_id) on checkQris() to prevent user spam clicks.
 * - Strict HMAC-SHA256 raw-body webhook signature verification with hash_equals().
 */
class MeldaPayApiClient
{
    public const MIN_AMOUNT_IDR = 1000;

    public const MAX_AMOUNT_IDR = 10000000;

    public function baseUrl(?PaymentGateway $gateway = null): string
    {
        $fromSetting = trim((string) SystemSetting::getValue('payment.meldapay.base_url', ''));
        if ($fromSetting !== '') {
            return rtrim($fromSetting, '/');
        }

        if ($gateway) {
            $creds = $gateway->getCredentials();
            $fromGw = trim((string) ($creds['api_endpoint'] ?? ''));
            if ($fromGw !== '') {
                return rtrim($fromGw, '/');
            }
        }

        $fromEnv = trim((string) config('netcontrol.meldapay.base_url', 'https://meldapay.com'));

        return rtrim($fromEnv !== '' ? $fromEnv : 'https://meldapay.com', '/');
    }

    public function apiKey(?PaymentGateway $gateway = null): string
    {
        $fromSetting = trim((string) SystemSetting::getValue('payment.meldapay.api_key', ''));
        if ($fromSetting !== '') {
            return $fromSetting;
        }

        if ($gateway) {
            $creds = $gateway->getCredentials();
            $fromGw = trim((string) ($creds['api_key'] ?? ''));
            if ($fromGw !== '') {
                return $fromGw;
            }
        }

        return trim((string) config('netcontrol.meldapay.api_key', ''));
    }

    public function webhookSecret(?PaymentGateway $gateway = null): string
    {
        $fromSetting = trim((string) SystemSetting::getValue('payment.meldapay.webhook_secret', ''));
        if ($fromSetting !== '') {
            return $fromSetting;
        }

        if ($gateway) {
            $creds = $gateway->getCredentials();
            $fromGw = trim((string) ($creds['signature_secret'] ?? $creds['webhook_secret'] ?? ''));
            if ($fromGw !== '') {
                return $fromGw;
            }
        }

        return trim((string) config('netcontrol.meldapay.webhook_secret', ''));
    }

    public function isConfigured(?PaymentGateway $gateway = null): bool
    {
        return $this->apiKey($gateway) !== '';
    }

    public function isSandboxKey(?PaymentGateway $gateway = null): bool
    {
        return str_starts_with(strtoupper($this->apiKey($gateway)), 'SBX_');
    }

    public function webhookUrl(): string
    {
        $appUrl = rtrim((string) config('app.url', 'https://trinet.web.id'), '/');

        return "{$appUrl}/api/webhooks/meldapay";
    }

    /**
     * Persist encrypted MeldaPay settings to system_settings and synchronize PaymentGateway row.
     *
     * @param  array{base_url?: string, api_key?: string, webhook_secret?: string}  $data
     */
    public function saveSettings(array $data, ?int $updatedBy = null): PaymentGateway
    {
        $baseUrl = rtrim(trim((string) ($data['base_url'] ?? '')), '/');
        if ($baseUrl !== '') {
            SystemSetting::setValue(
                'payment.meldapay.base_url',
                $baseUrl,
                'payment',
                'string',
                false,
                'MeldaPay API Base URL',
                $updatedBy
            );
        }

        if (! empty($data['api_key'])) {
            SystemSetting::setValue(
                'payment.meldapay.api_key',
                trim((string) $data['api_key']),
                'payment',
                'string',
                true,
                'Encrypted MeldaPay X-API-Key',
                $updatedBy
            );
        }

        if (! empty($data['webhook_secret'])) {
            SystemSetting::setValue(
                'payment.meldapay.webhook_secret',
                trim((string) $data['webhook_secret']),
                'payment',
                'string',
                true,
                'Encrypted MeldaPay Webhook HMAC-SHA256 Secret',
                $updatedBy
            );
        }

        $gw = PaymentGateway::query()->firstOrCreate(
            ['provider' => 'meldapay'],
            [
                'display_name' => 'MeldaPay (QRIS Otomatis)',
                'environment' => $this->isSandboxKey() ? 'sandbox' : 'production',
                'callback_url' => $this->webhookUrl(),
                'min_amount_idr' => self::MIN_AMOUNT_IDR,
                'max_amount_idr' => self::MAX_AMOUNT_IDR,
                'fee_flat_idr' => 0,
                'fee_percent' => 0,
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'config_notes' => 'QRIS otomatis via MeldaPay (https://meldapay.com). Mendukung API Key production & sandbox (SBX_).',
            ]
        );

        $gw->forceFill([
            'environment' => $this->isSandboxKey($gw) ? 'sandbox' : 'production',
            'callback_url' => $this->webhookUrl(),
            'min_amount_idr' => self::MIN_AMOUNT_IDR,
            'max_amount_idr' => self::MAX_AMOUNT_IDR,
            'is_configured' => $this->isConfigured($gw),
        ])->save();

        Cache::forget('meldapay:admin_balance');

        return $gw->fresh();
    }

    /**
     * GET /api/v1/balance
     *
     * @return array{success: bool, username?: ?string, email?: ?string, balance?: int, pending_balance?: int, total_balance?: int, error?: ?string, raw?: array}
     */
    public function getBalance(?PaymentGateway $gateway = null): array
    {
        if (! $this->isConfigured($gateway)) {
            return ['success' => false, 'error' => 'MeldaPay API Key belum dikonfigurasi.'];
        }

        $res = $this->requestGet('/api/v1/balance', [], $gateway);
        if (! $res['ok']) {
            return ['success' => false, 'error' => $res['error'], 'raw' => $res['data']];
        }

        $d = $res['data'];

        return [
            'success' => true,
            'username' => isset($d['username']) ? (string) $d['username'] : null,
            'email' => isset($d['email']) ? (string) $d['email'] : null,
            'balance' => (int) round((float) ($d['balance'] ?? 0)),
            'pending_balance' => (int) round((float) ($d['pending_balance'] ?? 0)),
            'total_balance' => (int) round((float) ($d['total_balance'] ?? 0)),
            'error' => null,
            'raw' => $d,
        ];
    }

    /**
     * GET /api/v1/create/qris?amount=<integer>
     *
     * @return array<string, mixed>
     */
    public function createQris(int $amount, ?PaymentGateway $gateway = null): array
    {
        if (! $this->isConfigured($gateway)) {
            return ['success' => false, 'error' => 'MeldaPay API Key belum dikonfigurasi.'];
        }

        if ($amount < self::MIN_AMOUNT_IDR || $amount > self::MAX_AMOUNT_IDR) {
            return [
                'success' => false,
                'error' => 'Nominal QRIS MeldaPay harus antara Rp1.000 hingga Rp10.000.000.',
            ];
        }

        $res = $this->requestGet('/api/v1/create/qris', ['amount' => $amount], $gateway);
        if (! $res['ok']) {
            return ['success' => false, 'error' => $res['error'], 'raw' => $res['data']];
        }

        $d = $res['data'];
        if (empty($d['invoice_id'])) {
            return [
                'success' => false,
                'error' => (string) ($d['error'] ?? $d['message'] ?? 'MeldaPay tidak mengembalikan invoice_id.'),
                'raw' => $d,
            ];
        }

        $respAmount = (int) round((float) ($d['amount'] ?? $amount));
        $fee = (int) round((float) ($d['fee'] ?? 0));
        $total = (int) round((float) ($d['total'] ?? $respAmount));
        $netAmount = (int) round((float) ($d['net_amount'] ?? ($total - $fee)));

        return [
            'success' => true,
            'invoice_id' => (string) $d['invoice_id'],
            'amount' => $respAmount,
            'fee' => $fee,
            'total' => $total,
            'net_amount' => $netAmount,
            'qris_image' => isset($d['qris_image']) ? (string) $d['qris_image'] : null,
            'qr_string' => isset($d['qr_string']) ? (string) $d['qr_string'] : null,
            'payment_link' => isset($d['payment_link']) ? (string) $d['payment_link'] : null,
            'expired_at' => isset($d['expired_at']) ? (string) $d['expired_at'] : null,
            'callback_url' => isset($d['callback_url']) ? (string) $d['callback_url'] : null,
            'error' => null,
            'raw' => $d,
        ];
    }

    /**
     * GET /api/v1/check/qris?invoice_id=<invoice_id>
     * Uses a 5-second per-invoice cooldown cache on pending results so rapid user clicks
     * never exceed MeldaPay's 2 req/sec per-IP rate limit.
     *
     * @return array<string, mixed>
     */
    public function checkQris(string $invoiceId, ?PaymentGateway $gateway = null, bool $bypassCooldown = false): array
    {
        $invoiceId = trim($invoiceId);
        if ($invoiceId === '') {
            return ['success' => false, 'status' => 'unknown', 'error' => 'Invoice ID MeldaPay kosong.'];
        }

        if (! $this->isConfigured($gateway)) {
            return ['success' => false, 'status' => 'unconfigured', 'error' => 'MeldaPay API Key belum dikonfigurasi.'];
        }

        $cacheKey = "meldapay:check_qris:{$invoiceId}";
        $cacheSeconds = max(0, (int) config('netcontrol.meldapay.check_cache_seconds', 5));

        if (! $bypassCooldown && $cacheSeconds > 0 && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $res = $this->requestGet('/api/v1/check/qris', ['invoice_id' => $invoiceId], $gateway);
        if (! $res['ok']) {
            return [
                'success' => false,
                'invoice_id' => $invoiceId,
                'status' => 'error',
                'error' => $res['error'],
                'raw' => $res['data'],
            ];
        }

        $d = $res['data'];
        $status = strtolower(trim((string) ($d['status'] ?? 'pending')));
        $amount = isset($d['amount']) ? (int) round((float) $d['amount']) : null;
        $fee = isset($d['fee']) ? (int) round((float) $d['fee']) : 0;
        $total = isset($d['total']) ? (int) round((float) $d['total']) : $amount;
        $netAmount = isset($d['net_amount']) ? (int) round((float) $d['net_amount']) : ($total !== null ? $total - $fee : null);

        $normalized = [
            'success' => true,
            'invoice_id' => (string) ($d['invoice_id'] ?? $invoiceId),
            'amount' => $amount,
            'fee' => $fee,
            'total' => $total,
            'net_amount' => $netAmount,
            'status' => $status,
            'qris_image' => isset($d['qris_image']) ? (string) $d['qris_image'] : null,
            'payment_link' => isset($d['payment_link']) ? (string) $d['payment_link'] : null,
            'expired_at' => isset($d['expired_at']) ? (string) $d['expired_at'] : null,
            'created_at' => isset($d['created_at']) ? (string) $d['created_at'] : null,
            'callback_url' => isset($d['callback_url']) ? (string) $d['callback_url'] : null,
            'completed_at' => isset($d['completed_at']) ? (string) $d['completed_at'] : null,
            'error' => null,
            'raw' => $d,
        ];

        // Cache only transient pending responses to guard against rapid clicks
        if ($status === 'pending' && $cacheSeconds > 0) {
            Cache::put($cacheKey, $normalized, now()->addSeconds($cacheSeconds));
        } else {
            Cache::forget($cacheKey);
        }

        return $normalized;
    }

    /**
     * Strict HMAC-SHA256 verification against raw webhook body bytes.
     * NEVER re-encode JSON before calling this method.
     */
    public function verifyWebhookSignature(string $rawBody, string $signature, ?PaymentGateway $gateway = null): bool
    {
        $secret = $this->webhookSecret($gateway);
        $provided = trim($signature);

        if ($secret === '' || $provided === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $provided);
    }

    /**
     * Execute authenticated GET request against MeldaPay with rate-limit auto-retry.
     *
     * @param  array<string, mixed>  $query
     * @return array{ok: bool, status: int, data: array<string, mixed>, error: ?string}
     */
    protected function requestGet(string $path, array $query = [], ?PaymentGateway $gateway = null): array
    {
        $url = $this->baseUrl($gateway).$path;
        $apiKey = $this->apiKey($gateway);
        $timeout = max(3, (int) config('netcontrol.meldapay.timeout', 10));
        $retryDelayMs = max(0, (int) config('netcontrol.meldapay.rate_limit_retry_ms', 1100));
        $maxRetries = 2;

        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                /** @var Response $response */
                $response = Http::withHeaders([
                    'X-API-Key' => $apiKey,
                    'Accept' => 'application/json',
                ])
                    ->timeout($timeout)
                    ->get($url, $query);

                $status = $response->status();
                $json = $response->json();
                $data = is_array($json) ? $json : [];

                // Rate-limit guard: MeldaPay returns HTTP 200 with {"success": false, "error"/"message": "Terlalu banyak request..."}
                if ($status === 200 && array_key_exists('success', $data) && $data['success'] === false) {
                    if ($attempt < $maxRetries) {
                        if ($retryDelayMs > 0) {
                            usleep($retryDelayMs * 1000);
                        }

                        continue;
                    }

                    $errMsg = (string) ($data['error'] ?? $data['message'] ?? 'Terlalu banyak request ke MeldaPay. Coba lagi sebentar.');

                    return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => $errMsg];
                }

                if ($response->successful()) {
                    return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => null];
                }

                $errorMsg = $this->formatHttpError($status, $data);

                return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => $errorMsg];
            } catch (Throwable $e) {
                if ($attempt < $maxRetries) {
                    if ($retryDelayMs > 0) {
                        usleep(min($retryDelayMs, 500) * 1000);
                    }

                    continue;
                }

                return [
                    'ok' => false,
                    'status' => 0,
                    'data' => [],
                    'error' => 'Gagal menghubungi server MeldaPay: '.$e->getMessage(),
                ];
            }
        }

        return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'Permintaan ke MeldaPay gagal setelah beberapa kali percobaan.'];
    }

    /** @param array<string, mixed> $data */
    protected function formatHttpError(int $status, array $data): string
    {
        $rawError = trim((string) ($data['error'] ?? $data['message'] ?? ''));

        if ($status === 403 && (str_contains(strtoupper($rawError), 'ACCOUNT_SUSPENDED') || strtoupper((string) ($data['code'] ?? '')) === 'ACCOUNT_SUSPENDED')) {
            return 'Akun MeldaPay sedang ditangguhkan (ACCOUNT_SUSPENDED): '.($rawError ?: 'Hubungi support MeldaPay.');
        }

        if ($rawError !== '') {
            return "MeldaPay Error (HTTP {$status}): {$rawError}";
        }

        return match ($status) {
            400 => 'Permintaan ke MeldaPay tidak valid (HTTP 400). Periksa nominal (Rp1.000 – Rp10.000.000).',
            401 => 'API Key MeldaPay tidak valid atau ditolak (HTTP 401).',
            403 => 'Akses MeldaPay ditolak (HTTP 403).',
            404 => 'Data transaksi tidak ditemukan di MeldaPay (HTTP 404).',
            default => "Server MeldaPay sedang bermasalah (HTTP {$status}).",
        };
    }
}
