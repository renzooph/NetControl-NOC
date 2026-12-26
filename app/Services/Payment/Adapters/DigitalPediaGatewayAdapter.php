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

/**
 * DigitalPedia Adapter.
 * Remains explicitly "Not Configured" until official API endpoint, API key, and signature secret are configured.
 */
class DigitalPediaGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'digitalpedia';
    }

    public function displayName(): string
    {
        return 'DigitalPedia QRIS';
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
            return new CreateInvoiceResultDTO(false, errorMessage: 'DigitalPedia is not configured. Supply official API endpoint, API key, and signature secret.');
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
                    'callback_url' => $gateway->callback_url,
                ]);

            $data = $response->json() ?? [];
            if (! $response->successful()) {
                return new CreateInvoiceResultDTO(false, rawResponse: $data, errorMessage: $data['message'] ?? 'DigitalPedia API error HTTP '.$response->status());
            }

            return new CreateInvoiceResultDTO(
                success: true,
                gatewayReference: (string) ($data['reference'] ?? $data['id'] ?? $order->order_code),
                qrisPayload: $data['qris_payload'] ?? $data['qr_string'] ?? null,
                qrisImageUrl: $data['qr_url'] ?? null,
                rawResponse: $data,
                isSimulated: $gateway->environment !== 'production',
            );
        } catch (Throwable $e) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'DigitalPedia request failed: '.$e->getMessage());
        }
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $secret = (string) ($gateway->getCredentials()['signature_secret'] ?? '');
        $sig = (string) ($request->header('X-Signature') ?: $request->header('X-Callback-Signature', ''));
        $data = $request->all();

        if ($secret === '' || $sig === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'DigitalPedia signature secret or header missing.', rawData: $data);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $valid = hash_equals($expected, $sig);
        $status = strtolower((string) ($data['status'] ?? 'unknown'));
        $normalized = in_array($status, ['paid', 'settled', 'success'], true) ? 'paid' : $status;
        $orderCode = (string) ($data['order_id'] ?? $data['merchant_ref'] ?? '');

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "digitalpedia:{$orderCode}:{$normalized}",
            orderCode: $orderCode,
            gatewayReference: (string) ($data['reference'] ?? $orderCode),
            amountIdr: isset($data['amount']) ? (int) $data['amount'] : null,
            currency: strtoupper((string) ($data['currency'] ?? 'IDR')),
            merchantId: $data['merchant_id'] ?? null,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'DigitalPedia signature verification failed.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        return ['verified' => false, 'status' => 'unsupported', 'amount_idr' => null, 'message' => 'Configure DigitalPedia official status endpoint to enable polling.'];
    }
}
