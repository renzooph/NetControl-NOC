<?php

namespace App\Services\Payment\Adapters;

use App\Domain\Payment\Contracts\PaymentGatewayInterface;
use App\Domain\Payment\DTO\CreateInvoiceResultDTO;
use App\Domain\Payment\DTO\WebhookVerificationDTO;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use Illuminate\Http\Request;

/**
 * Local Sandbox QRIS Simulator.
 * Always flags invoices & transactions as is_simulated=true so sandbox traffic
 * is strictly segregated from production financial reports.
 */
class SandboxGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'sandbox';
    }

    public function displayName(): string
    {
        return 'QRIS Sandbox Simulator';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        return true;
    }

    public function signingSecret(PaymentGateway $gateway): string
    {
        $creds = $gateway->getCredentials();

        return (string) ($creds['signature_secret'] ?? hash('sha256', 'netcontrol-sandbox-'.config('app.key')));
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        $ref = 'SBX-'.$order->order_code;
        // Deterministic EMV-style test QRIS payload (clearly labelled SANDBOX, non-spendable)
        $payload = "00020101021226380016ID.NETCONTROL.SBX0214{$ref}520448145303360540".strlen((string) $order->amount_idr).$order->amount_idr."5802ID5914NETCONTROL_SBX6007JAKARTA6304ABCD";

        return new CreateInvoiceResultDTO(
            success: true,
            gatewayReference: $ref,
            qrisPayload: $payload,
            qrisImageUrl: null,
            rawResponse: ['mode' => 'sandbox_simulator', 'reference' => $ref],
            isSimulated: true,
        );
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Sandbox-Signature', '');
        $data = $request->all();

        if ($signature === '') {
            return new WebhookVerificationDTO(false, errorMessage: 'Missing X-Sandbox-Signature header.', rawData: $data);
        }

        $expected = hash_hmac('sha256', $rawBody, $this->signingSecret($gateway));
        $valid = hash_equals($expected, $signature);

        $orderCode = (string) ($data['order_code'] ?? $data['order_id'] ?? '');
        $status = strtolower((string) ($data['status'] ?? 'unknown'));
        $normalized = match ($status) {
            'paid', 'settlement', 'settled' => 'paid',
            'pending' => 'pending',
            'expired' => 'expired',
            'failed', 'cancelled' => 'failed',
            'refunded' => 'refunded',
            default => 'unknown',
        };
        $eventId = (string) ($data['event_id'] ?? ($orderCode.':'.$normalized));

        return new WebhookVerificationDTO(
            signatureValid: $valid,
            eventKey: "sandbox:{$eventId}",
            orderCode: $orderCode,
            gatewayReference: (string) ($data['reference'] ?? ('SBX-'.$orderCode)),
            amountIdr: isset($data['amount_idr']) ? (int) $data['amount_idr'] : null,
            currency: strtoupper((string) ($data['currency'] ?? 'IDR')),
            merchantId: $data['merchant_id'] ?? $gateway->merchant_id,
            normalizedStatus: $normalized,
            errorMessage: $valid ? null : 'Sandbox HMAC-SHA256 signature mismatch.',
            rawData: $data,
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        return [
            'verified' => true,
            'status' => $order->payment_status,
            'amount_idr' => (int) $order->amount_idr,
            'message' => 'Sandbox order status returned from local ledger.',
        ];
    }
}
