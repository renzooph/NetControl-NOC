<?php

namespace App\Services\Payment\Adapters;

use App\Domain\Payment\Contracts\PaymentGatewayInterface;
use App\Domain\Payment\DTO\CreateInvoiceResultDTO;
use App\Domain\Payment\DTO\WebhookVerificationDTO;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use App\Services\Payment\Clients\MeldaPayApiClient;
use Illuminate\Http\Request;

class MeldaPayGatewayAdapter implements PaymentGatewayInterface
{
    public function __construct(
        protected MeldaPayApiClient $client,
    ) {}

    public function providerKey(): string
    {
        return 'meldapay';
    }

    public function displayName(): string
    {
        return 'MeldaPay (QRIS Otomatis)';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        return $this->client->isConfigured($gateway);
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'MeldaPay API Key belum dikonfigurasi.');
        }

        $res = $this->client->createQris((int) $order->amount_idr, $gateway);
        if (! $res['success']) {
            return new CreateInvoiceResultDTO(
                success: false,
                rawResponse: $res['raw'] ?? [],
                errorMessage: (string) ($res['error'] ?? 'Gagal membuat QRIS MeldaPay.'),
            );
        }

        return new CreateInvoiceResultDTO(
            success: true,
            gatewayReference: (string) $res['invoice_id'],
            qrisPayload: $res['qr_string'] ?? null,
            qrisImageUrl: $res['qris_image'] ?? null,
            rawResponse: $res['raw'] ?? [],
            isSimulated: $this->client->isSandboxKey($gateway),
            paymentLink: $res['payment_link'] ?? null,
            feeIdr: (int) ($res['fee'] ?? 0),
            totalPaidIdr: (int) ($res['total'] ?? $order->amount_idr),
            netAmountIdr: (int) ($res['net_amount'] ?? $order->amount_idr),
            expiresAtIso: $res['expired_at'] ?? null,
        );
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Signature', '');
        $valid = $this->client->verifyWebhookSignature($rawBody, $signature, $gateway);

        $decoded = json_decode($rawBody, true);
        $payload = is_array($decoded) ? $decoded : $request->all();
        $event = (string) ($payload['event'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $invoiceId = isset($data['invoice_id']) ? (string) $data['invoice_id'] : null;
        $status = strtolower((string) ($data['status'] ?? 'unknown'));
        $normalized = match (true) {
            $event === 'deposit.paid' && $status === 'paid' => 'paid',
            $status === 'expired' => 'expired',
            $status === 'failed' => 'failed',
            $status === 'pending' => 'pending',
            default => 'unknown',
        };

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: $invoiceId ? "meldapay:{$event}:{$invoiceId}:{$status}" : null,
            orderCode: $invoiceId,
            gatewayReference: $invoiceId,
            amountIdr: isset($data['amount']) ? (int) round((float) $data['amount']) : null,
            currency: 'IDR',
            merchantId: null,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'Invalid signature',
            rawData: $payload,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        if (! $order->gateway_reference) {
            return [
                'verified' => false,
                'status' => $order->payment_status,
                'amount_idr' => null,
                'message' => 'Referensi invoice MeldaPay tidak ditemukan.',
            ];
        }

        $res = $this->client->checkQris((string) $order->gateway_reference, $gateway);
        if (! $res['success']) {
            return [
                'verified' => false,
                'status' => 'error',
                'amount_idr' => null,
                'message' => (string) ($res['error'] ?? 'Gagal memeriksa status MeldaPay.'),
            ];
        }

        return [
            'verified' => true,
            'status' => (string) ($res['status'] ?? 'pending'),
            'amount_idr' => $res['amount'] ?? null,
            'fee_idr' => $res['fee'] ?? 0,
            'total_paid_idr' => $res['total'] ?? null,
            'net_amount_idr' => $res['net_amount'] ?? null,
            'completed_at' => $res['completed_at'] ?? null,
            'message' => 'Status MeldaPay: '.strtoupper((string) ($res['status'] ?? 'pending')),
        ];
    }
}
