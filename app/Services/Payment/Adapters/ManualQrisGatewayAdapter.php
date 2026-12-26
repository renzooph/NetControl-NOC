<?php

namespace App\Services\Payment\Adapters;

use App\Domain\Payment\Contracts\PaymentGatewayInterface;
use App\Domain\Payment\DTO\CreateInvoiceResultDTO;
use App\Domain\Payment\DTO\WebhookVerificationDTO;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use Illuminate\Http\Request;

class ManualQrisGatewayAdapter implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'manual_qris';
    }

    public function displayName(): string
    {
        return 'Manual QRIS (Admin Confirmed)';
    }

    public function isConfigured(PaymentGateway $gateway): bool
    {
        $creds = $gateway->getCredentials();

        return ! empty($creds['static_qris_payload']) || ! empty($creds['qris_image_url']);
    }

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO
    {
        if (! $this->isConfigured($gateway)) {
            return new CreateInvoiceResultDTO(false, errorMessage: 'Manual QRIS static payload or QR image URL is not configured.');
        }

        $creds = $gateway->getCredentials();

        return new CreateInvoiceResultDTO(
            success: true,
            gatewayReference: 'MAN-'.$order->order_code,
            qrisPayload: $creds['static_qris_payload'] ?? null,
            qrisImageUrl: $creds['qris_image_url'] ?? null,
            rawResponse: ['mode' => 'manual_qris_admin_confirm'],
            isSimulated: false,
        );
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        return new WebhookVerificationDTO(
            signatureValid: false,
            errorMessage: 'Manual QRIS does not accept external webhooks. Confirm payments via Admin Dashboard.',
            rawData: $request->all()
        );
    }

    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array
    {
        return [
            'verified' => true,
            'status' => $order->payment_status,
            'amount_idr' => (int) $order->amount_idr,
            'message' => 'Awaiting manual admin confirmation.',
        ];
    }
}
