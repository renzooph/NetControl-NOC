<?php

namespace App\Services\Payment\Adapters;

use App\Domain\Payment\Contracts\PaymentGatewayInterface;
use App\Domain\Payment\DTO\CreateInvoiceResultDTO;
use App\Domain\Payment\DTO\WebhookVerificationDTO;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * DOKU Jokul Checkout Payment Gateway Adapter (QRIS & Virtual Account).
 * Official Docs: https://developers.doku.com/
 * Remains "Not Configured" until DOKU_CLIENT_ID & DOKU_SECRET_KEY (or encrypted DB credentials) are supplied.
 */
class DokuGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'doku';
    }

    public function displayName(): string
    {
        return 'DOKU Jokul (QRIS & VA)';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        $creds = $gateway->getCredentials();
        $clientId = $gateway->merchant_id ?: env('DOKU_CLIENT_ID');
        $secretKey = $creds['secret_key'] ?? $creds['signature_secret'] ?? env('DOKU_SECRET_KEY');

        return ! empty($clientId) && ! empty($secretKey);
    }

    protected function clientId(PaymentGateway $gateway): string
    {
        return (string) ($gateway->merchant_id ?: env('DOKU_CLIENT_ID', ''));
    }

    protected function secretKey(PaymentGateway $gateway): string
    {
        $creds = $gateway->getCredentials();

        return (string) ($creds['secret_key'] ?? $creds['signature_secret'] ?? env('DOKU_SECRET_KEY', ''));
    }

    protected function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->environment === 'production'
            ? 'https://api.doku.com'
            : 'https://api-sandbox.doku.com';
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'DOKU Client-Id atau Secret Key belum dikonfigurasi.');
        }

        $clientId = $this->clientId($gateway);
        $secretKey = $this->secretKey($gateway);
        $targetPath = '/checkout/v1/payment';
        $requestId = Str::uuid()->toString();
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');

        $bodyArr = [
            'order' => [
                'amount' => (int) $order->amount_idr,
                'invoice_number' => $order->order_code,
                'currency' => 'IDR',
                'callback_url' => $gateway->callback_url ?: url('/api/v1/webhooks/doku'),
            ],
            'payment' => [
                'payment_due_date' => max(15, (int) config('netcontrol.hotspot.order_expiry_minutes', 15)),
            ],
            'customer' => [
                'name' => 'Pelanggan TRINET',
                'phone' => $order->customer_whatsapp ?: '6281234567890',
                'email' => 'customer@trinet.web.id',
            ],
        ];

        $rawJson = json_encode($bodyArr, JSON_UNESCAPED_SLASHES);
        $digest = base64_encode(hash('sha256', (string) $rawJson, true));
        $component = "Client-Id:{$clientId}\nRequest-Id:{$requestId}\nRequest-Timestamp:{$timestamp}\nRequest-Target:{$targetPath}\nDigest:{$digest}";
        $signature = 'HMACSHA256='.base64_encode(hash_hmac('sha256', $component, $secretKey, true));

        try {
            $resp = Http::withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $timestamp,
                'Signature' => $signature,
            ])->withBody((string) $rawJson, 'application/json')
                ->timeout(15)
                ->post($this->baseUrl($gateway).$targetPath);

            $data = $resp->json() ?? [];
            if (! $resp->successful() || empty($data['response']['payment']['url'])) {
                return new CreateInvoiceResultDTO(false, rawResponse: $data, errorMessage: $data['error']['message'] ?? 'DOKU Checkout gagal (HTTP '.$resp->status().').');
            }

            return new CreateInvoiceResultDTO(
                success: true,
                gatewayReference: (string) ($data['response']['payment']['token_id'] ?? $order->order_code),
                qrisPayload: $data['response']['payment']['url'] ?? null,
                qrisImageUrl: $data['response']['payment']['url'] ?? null,
                rawResponse: $data,
                isSimulated: $gateway->environment !== 'production',
            );
        } catch (Throwable $e) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'DOKU error: '.$e->getMessage());
        }
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $clientId = $this->clientId($gateway);
        $secretKey = $this->secretKey($gateway);
        $data = $request->all();

        $reqClientId = (string) $request->header('Client-Id', '');
        $requestId = (string) $request->header('Request-Id', '');
        $timestamp = (string) $request->header('Request-Timestamp', '');
        $signature = (string) $request->header('Signature', '');
        $targetPath = '/'.ltrim($request->path(), '/');

        if ($clientId === '' || $secretKey === '' || $signature === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'DOKU Client-Id, Secret Key, or Signature header missing.', rawData: $data);
        }

        $digest = base64_encode(hash('sha256', $request->getContent(), true));
        $component = "Client-Id:{$reqClientId}\nRequest-Id:{$requestId}\nRequest-Timestamp:{$timestamp}\nRequest-Target:{$targetPath}\nDigest:{$digest}";
        $expected = 'HMACSHA256='.base64_encode(hash_hmac('sha256', $component, $secretKey, true));
        $valid = hash_equals($expected, $signature) && hash_equals($clientId, $reqClientId);

        $orderCode = (string) ($data['order']['invoice_number'] ?? '');
        $amount = isset($data['order']['amount']) ? (int) round((float) $data['order']['amount']) : null;
        $statusRaw = strtoupper((string) ($data['transaction']['status'] ?? ''));
        $normalized = match ($statusRaw) {
            'SUCCESS' => 'paid',
            'FAILED' => 'failed',
            'EXPIRED' => 'expired',
            default => 'pending',
        };
        $ref = (string) ($data['transaction']['original_request_id'] ?? $requestId ?: $orderCode);

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "doku:{$orderCode}:{$statusRaw}",
            orderCode: $orderCode,
            gatewayReference: $ref,
            amountIdr: $amount,
            currency: 'IDR',
            merchantId: $reqClientId,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'DOKU HMACSHA256 signature verification failed.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        return ['verified' => false, 'status' => $order->payment_status, 'amount_idr' => (int) $order->amount_idr, 'message' => 'DOKU mengandalkan webhook notification terverifikasi HMACSHA256.'];
    }
}
