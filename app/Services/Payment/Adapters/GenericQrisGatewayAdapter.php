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

class GenericQrisGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'generic_qris';
    }

    public function displayName(): string
    {
        return 'Generic QRIS Provider';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        $creds = $gateway->getCredentials();

        return ! empty($creds['api_endpoint'])
            && ! empty($creds['api_key'])
            && ! empty($creds['signature_secret']);
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Generic QRIS provider endpoint, API key, or signature secret is not configured.');
        }

        $creds = $gateway->getCredentials();
        try {
            $response = Http::withToken((string) $creds['api_key'])
                ->acceptJson()
                ->timeout(15)
                ->post((string) $creds['api_endpoint'], [
                    'merchant_id' => $gateway->merchant_id,
                    'order_id' => $order->order_code,
                    'amount' => (int) $order->amount_idr,
                    'currency' => 'IDR',
                    'expires_at' => $order->expires_at->toIso8601String(),
                    'callback_url' => $gateway->callback_url,
                ]);

            $data = $response->json() ?? [];
            if (! $response->successful()) {
                return new CreateInvoiceResultDTO(false, rawResponse: $data, errorMessage: $data['message'] ?? 'Generic QRIS API error HTTP '.$response->status());
            }

            return new CreateInvoiceResultDTO(
                success: true,
                gatewayReference: (string) ($data['reference'] ?? $order->order_code),
                qrisPayload: $data['qris_payload'] ?? $data['qr_string'] ?? null,
                qrisImageUrl: $data['qr_url'] ?? null,
                rawResponse: $data,
                isSimulated: $gateway->environment !== 'production',
            );
        } catch (Throwable $e) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Generic QRIS request error: '.$e->getMessage());
        }
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $secret = (string) ($gateway->getCredentials()['signature_secret'] ?? '');
        $sig = (string) $request->header('X-Signature', '');
        $data = $request->all();

        if ($secret === '' || $sig === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'Missing X-Signature header or configured secret.', rawData: $data);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $valid = hash_equals($expected, $sig);
        $orderCode = (string) ($data['order_id'] ?? '');
        $status = strtolower((string) ($data['status'] ?? 'unknown'));
        $normalized = in_array($status, ['paid', 'settlement', 'success'], true) ? 'paid' : $status;

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "generic_qris:{$orderCode}:{$normalized}",
            orderCode: $orderCode,
            gatewayReference: (string) ($data['reference'] ?? $orderCode),
            amountIdr: isset($data['amount']) ? (int) $data['amount'] : null,
            currency: strtoupper((string) ($data['currency'] ?? 'IDR')),
            merchantId: $data['merchant_id'] ?? null,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'HMAC-SHA256 webhook signature invalid.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        return ['verified' => false, 'status' => 'unsupported', 'amount_idr' => null, 'message' => 'Generic QRIS relies on signed webhook delivery.'];
    }
}
