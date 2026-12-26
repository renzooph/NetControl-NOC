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

class TripayGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'tripay';
    }

    public function displayName(): string
    {
        return 'Tripay QRIS';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        $creds = $gateway->getCredentials();

        return ! empty($gateway->merchant_id)
            && ! empty($creds['api_key'])
            && ! empty($creds['secret_key']);
    }

    protected function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->environment === 'production'
            ? 'https://tripay.co.id/api'
            : 'https://tripay.co.id/api-sandbox';
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Tripay merchant code, API key, or private key is not configured.');
        }

        $creds = $gateway->getCredentials();
        $merchantCode = (string) $gateway->merchant_id;
        $apiKey = (string) $creds['api_key'];
        $privateKey = (string) $creds['secret_key'];
        $amount = (int) $order->amount_idr;
        $signature = hash_hmac('sha256', $merchantCode.$order->order_code.$amount, $privateKey);

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl($gateway).'/transaction/create', [
                    'method' => 'QRIS',
                    'merchant_ref' => $order->order_code,
                    'amount' => $amount,
                    'customer_name' => 'Hotspot Customer',
                    'customer_email' => 'hotspot@'.config('netcontrol.hotspot.public_domain', 'noc.3bersaudaraa.web.id'),
                    'customer_phone' => $order->customer_whatsapp ?: '080000000000',
                    'order_items' => [[
                        'sku' => $order->profile?->code ?? 'VOUCHER',
                        'name' => $order->profile?->name ?? 'Hotspot Voucher',
                        'price' => (int) ($order->amount_idr / max(1, $order->quantity)),
                        'quantity' => $order->quantity,
                    ]],
                    'expired_time' => $order->expires_at->timestamp,
                    'signature' => $signature,
                ]);

            $json = $response->json() ?? [];
            $data = $json['data'] ?? [];

            if (! $response->successful() || empty($json['success'])) {
                return new CreateInvoiceResultDTO(false, rawResponse: $json, errorMessage: $json['message'] ?? 'Tripay invoice creation failed.');
            }

            return new CreateInvoiceResultDTO(
                success: true,
                gatewayReference: (string) ($data['reference'] ?? $order->order_code),
                qrisPayload: $data['qr_string'] ?? null,
                qrisImageUrl: $data['qr_url'] ?? null,
                rawResponse: $json,
                isSimulated: $gateway->environment !== 'production',
            );
        } catch (Throwable $e) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Tripay request error: '.$e->getMessage());
        }
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $creds = $gateway->getCredentials();
        $privateKey = (string) ($creds['secret_key'] ?? '');
        $rawBody = $request->getContent();
        $callbackSignature = (string) $request->header('X-Callback-Signature', '');
        $data = $request->all();

        if ($privateKey === '' || $callbackSignature === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'Missing Tripay private key or X-Callback-Signature.', rawData: $data);
        }

        $expected = hash_hmac('sha256', $rawBody, $privateKey);
        $valid = hash_equals($expected, $callbackSignature);

        $statusRaw = strtoupper((string) ($data['status'] ?? ''));
        $normalized = match ($statusRaw) {
            'PAID' => 'paid',
            'UNPAID' => 'pending',
            'EXPIRED' => 'expired',
            'FAILED' => 'failed',
            'REFUND' => 'refunded',
            default => 'unknown',
        };

        $ref = (string) ($data['reference'] ?? ($data['merchant_ref'] ?? ''));

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "tripay:{$ref}:{$statusRaw}",
            orderCode: (string) ($data['merchant_ref'] ?? ''),
            gatewayReference: $ref,
            amountIdr: isset($data['total_amount']) ? (int) $data['total_amount'] : (isset($data['amount_received']) ? (int) $data['amount_received'] : null),
            currency: 'IDR',
            merchantId: null,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'Tripay webhook signature mismatch.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        if (! $this->isConfigured($gateway) || ! $order->gateway_reference) {
            return ['verified' => false, 'status' => 'unconfigured', 'amount_idr' => null, 'message' => 'Tripay not configured or missing reference.'];
        }

        $apiKey = (string) ($gateway->getCredentials()['api_key'] ?? '');

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(10)
                ->get($this->baseUrl($gateway).'/transaction/detail', ['reference' => $order->gateway_reference]);

            $json = $response->json() ?? [];
            $data = $json['data'] ?? [];
            $status = strtolower((string) ($data['status'] ?? 'pending'));

            return [
                'verified' => $response->successful() && ! empty($json['success']),
                'status' => $status === 'paid' ? 'paid' : $status,
                'amount_idr' => isset($data['amount']) ? (int) $data['amount'] : null,
                'message' => (string) ($json['message'] ?? 'Status fetched.'),
            ];
        } catch (Throwable $e) {
            return ['verified' => false, 'status' => 'error', 'amount_idr' => null, 'message' => $e->getMessage()];
        }
    }
}
