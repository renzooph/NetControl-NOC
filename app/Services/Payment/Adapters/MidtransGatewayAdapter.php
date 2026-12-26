<?php

namespace App\Services\Payment\Adapters;

use App\Domain\Payment\Contracts\PaymentGatewayInterface;
use App\Domain\Payment\DTO\CreateInvoiceResultDTO;
use App\Domain\Payment\DTO\WebhookVerificationDTO;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class MidtransGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'midtrans';
    }

    public function displayName(): string
    {
        return 'Midtrans QRIS';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        $creds = $gateway->getCredentials();

        return ! empty($creds['server_key']);
    }

    protected function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->environment === 'production'
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Midtrans Server Key is not configured.');
        }

        $creds = $gateway->getCredentials();
        $serverKey = (string) $creds['server_key'];

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl($gateway).'/v2/charge', [
                    'payment_type' => 'qris',
                    'transaction_details' => [
                        'order_id' => $order->order_code,
                        'gross_amount' => (int) $order->amount_idr,
                    ],
                    'qris' => [
                        'acquirer' => 'gopay',
                    ],
                    'custom_expiry' => [
                        'expiry_duration' => max(5, (int) config('netcontrol.hotspot.order_expiry_minutes', 15)),
                        'unit' => 'minute',
                    ],
                ]);

            $data = $response->json() ?? [];
            $statusCode = (string) ($data['status_code'] ?? '');

            if (! $response->successful() || ! in_array($statusCode, ['200', '201'], true)) {
                return new CreateInvoiceResultDTO(
                    success: false,
                    rawResponse: $data,
                    errorMessage: $data['status_message'] ?? 'Midtrans charge failed (HTTP '.$response->status().').'
                );
            }

            $qrAction = collect($data['actions'] ?? [])->firstWhere('name', 'generate-qr-code');

            return new CreateInvoiceResultDTO(
                success: true,
                gatewayReference: (string) ($data['transaction_id'] ?? $order->order_code),
                qrisPayload: $data['qr_string'] ?? null,
                qrisImageUrl: $qrAction['url'] ?? null,
                rawResponse: $data,
                isSimulated: $gateway->environment !== 'production',
            );
        } catch (Throwable $e) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Midtrans request error: '.$e->getMessage());
        }
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $creds = $gateway->getCredentials();
        $serverKey = (string) ($creds['server_key'] ?? '');
        $data = $request->all();

        $orderId = (string) ($data['order_id'] ?? '');
        $statusCode = (string) ($data['status_code'] ?? '');
        $grossAmount = (string) ($data['gross_amount'] ?? '');
        $signatureKey = (string) ($data['signature_key'] ?? '');

        if ($serverKey === '' || $orderId === '' || $signatureKey === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'Missing Midtrans server key or signature fields.', rawData: $data);
        }

        // Official Midtrans SHA-512 signature: SHA512(order_id + status_code + gross_amount + ServerKey)
        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
        $valid = hash_equals($expected, $signatureKey);

        $txStatus = strtolower((string) ($data['transaction_status'] ?? ''));
        $fraudStatus = strtolower((string) ($data['fraud_status'] ?? 'accept'));

        $normalized = match (true) {
            in_array($txStatus, ['settlement', 'capture'], true) && $fraudStatus === 'accept' => 'paid',
            $txStatus === 'pending' => 'pending',
            $txStatus === 'expire' => 'expired',
            in_array($txStatus, ['deny', 'cancel', 'failure'], true) => 'failed',
            in_array($txStatus, ['refund', 'partial_refund'], true) => 'refunded',
            default => 'unknown',
        };

        $txId = (string) ($data['transaction_id'] ?? $orderId);

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "midtrans:{$txId}:{$txStatus}",
            orderCode: $orderId,
            gatewayReference: $txId,
            amountIdr: is_numeric($grossAmount) ? (int) round((float) $grossAmount) : null,
            currency: strtoupper((string) ($data['currency'] ?? 'IDR')),
            merchantId: $data['merchant_id'] ?? null,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'Midtrans signature verification failed.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        if (! $this->isConfigured($gateway)) {
            return ['verified' => false, 'status' => 'unconfigured', 'amount_idr' => null, 'message' => 'Midtrans not configured.'];
        }

        $serverKey = (string) ($gateway->getCredentials()['server_key'] ?? '');

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(10)
                ->get($this->baseUrl($gateway)."/v2/{$order->order_code}/status");

            $data = $response->json() ?? [];
            $txStatus = strtolower((string) ($data['transaction_status'] ?? ''));
            $normalized = in_array($txStatus, ['settlement', 'capture'], true) ? 'paid' : ($txStatus ?: 'pending');

            return [
                'verified' => $response->successful(),
                'status' => $normalized,
                'amount_idr' => isset($data['gross_amount']) ? (int) round((float) $data['gross_amount']) : null,
                'message' => (string) ($data['status_message'] ?? 'Status fetched.'),
            ];
        } catch (Throwable $e) {
            return ['verified' => false, 'status' => 'error', 'amount_idr' => null, 'message' => $e->getMessage()];
        }
    }
}
