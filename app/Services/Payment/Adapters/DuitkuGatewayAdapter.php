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
 * Duitku POP / V2 Payment Gateway Adapter (QRIS & Virtual Account).
 * Official Docs: https://docs.duitku.com/api/id/
 * Remains "Not Configured" until DUITKU_MERCHANT_CODE & DUITKU_API_KEY (or encrypted DB credentials) are supplied.
 */
class DuitkuGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'duitku';
    }

    public function displayName(): string
    {
        return 'Duitku (QRIS & VA)';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        $creds = $gateway->getCredentials();
        $merchantCode = $gateway->merchant_id ?: env('DUITKU_MERCHANT_CODE');
        $apiKey = $creds['api_key'] ?? env('DUITKU_API_KEY');

        return ! empty($merchantCode) && ! empty($apiKey);
    }

    protected function merchantCode(PaymentGateway $gateway): string
    {
        return (string) ($gateway->merchant_id ?: env('DUITKU_MERCHANT_CODE', ''));
    }

    protected function apiKey(PaymentGateway $gateway): string
    {
        $creds = $gateway->getCredentials();

        return (string) ($creds['api_key'] ?? env('DUITKU_API_KEY', ''));
    }

    protected function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->environment === 'production'
            ? 'https://passport.duitku.com/webapi/api/merchant'
            : 'https://sandbox.duitku.com/webapi/api/merchant';
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Duitku Merchant Code atau API Key belum dikonfigurasi.');
        }

        $merchantCode = $this->merchantCode($gateway);
        $apiKey = $this->apiKey($gateway);
        $amount = (int) $order->amount_idr;
        // Official Duitku V2 Inquiry signature: MD5(merchantCode + merchantOrderId + paymentAmount + apiKey)
        $signature = md5($merchantCode.$order->order_code.$amount.$apiKey);

        try {
            $response = Http::acceptJson()
                ->timeout(15)
                ->post($this->baseUrl($gateway).'/v2/inquiry', [
                    'merchantCode' => $merchantCode,
                    'paymentAmount' => $amount,
                    'paymentMethod' => 'SP', // ShopeePay / QRIS standard Duitku code (or NQ for Nobu QRIS)
                    'merchantOrderId' => $order->order_code,
                    'productDetails' => 'TRINET Voucher '.($order->profile?->name ?? 'Hotspot'),
                    'email' => 'customer@trinet.web.id',
                    'phoneNumber' => $order->customer_whatsapp ?: '081234567890',
                    'callbackUrl' => $gateway->callback_url ?: url('/api/v1/webhooks/duitku'),
                    'returnUrl' => url('/cek-pesanan'),
                    'expiryPeriod' => max(5, (int) config('netcontrol.hotspot.order_expiry_minutes', 15)),
                    'signature' => $signature,
                ]);

            $data = $response->json() ?? [];
            if (! $response->successful() || ($data['statusCode'] ?? '') !== '00') {
                return new CreateInvoiceResultDTO(
                    success: false,
                    rawResponse: $data,
                    errorMessage: $data['statusMessage'] ?? $data['Message'] ?? 'Duitku inquiry gagal (HTTP '.$response->status().').'
                );
            }

            return new CreateInvoiceResultDTO(
                success: true,
                gatewayReference: (string) ($data['reference'] ?? $order->order_code),
                qrisPayload: $data['qrString'] ?? null,
                qrisImageUrl: $data['paymentUrl'] ?? null,
                rawResponse: $data,
                isSimulated: $gateway->environment !== 'production',
            );
        } catch (Throwable $e) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Duitku error: '.$e->getMessage());
        }
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $merchantCode = $this->merchantCode($gateway);
        $apiKey = $this->apiKey($gateway);
        $data = $request->all();

        $reqMerchant = (string) ($data['merchantCode'] ?? '');
        $amount = (string) ($data['amount'] ?? '');
        $orderId = (string) ($data['merchantOrderId'] ?? '');
        $signature = (string) ($data['signature'] ?? '');
        $resultCode = (string) ($data['resultCode'] ?? '');
        $reference = (string) ($data['reference'] ?? $orderId);

        if ($merchantCode === '' || $apiKey === '' || $orderId === '' || $signature === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'Duitku credentials or callback signature missing.', rawData: $data);
        }

        // Official Duitku callback signature: MD5(merchantCode + amount + merchantOrderId + apiKey)
        $expected = md5($reqMerchant.$amount.$orderId.$apiKey);
        $valid = hash_equals($expected, $signature) && hash_equals($merchantCode, $reqMerchant);

        $normalized = match ($resultCode) {
            '00' => 'paid',
            '01' => 'failed',
            default => 'pending',
        };

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "duitku:{$reference}:{$resultCode}",
            orderCode: $orderId,
            gatewayReference: $reference,
            amountIdr: is_numeric($amount) ? (int) round((float) $amount) : null,
            currency: 'IDR',
            merchantId: $reqMerchant,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'Duitku callback MD5 signature verification failed.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        if (! $this->isConfigured($gateway)) {
            return ['verified' => false, 'status' => 'unconfigured', 'amount_idr' => null, 'message' => 'Duitku belum dikonfigurasi.'];
        }

        $merchantCode = $this->merchantCode($gateway);
        $apiKey = $this->apiKey($gateway);
        $signature = md5($merchantCode.$order->order_code.$apiKey);

        try {
            $resp = Http::acceptJson()->timeout(10)->post($this->baseUrl($gateway).'/transactionStatus', [
                'merchantCode' => $merchantCode,
                'merchantOrderId' => $order->order_code,
                'signature' => $signature,
            ]);
            $data = $resp->json() ?? [];
            $code = (string) ($data['statusCode'] ?? '');

            return [
                'verified' => $resp->successful(),
                'status' => $code === '00' ? 'paid' : ($code === '02' ? 'failed' : 'pending'),
                'amount_idr' => isset($data['amount']) ? (int) round((float) $data['amount']) : null,
                'message' => (string) ($data['statusMessage'] ?? 'Status fetched.'),
            ];
        } catch (Throwable $e) {
            return ['verified' => false, 'status' => 'error', 'amount_idr' => null, 'message' => $e->getMessage()];
        }
    }
}
