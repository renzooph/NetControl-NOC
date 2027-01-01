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
        $staticPayload = trim((string) ($creds['static_qris_payload'] ?? ''));
        $dynamicPayload = $staticPayload !== ''
            ? self::buildDynamicQris($staticPayload, (int) $order->amount_idr)
            : null;

        return new CreateInvoiceResultDTO(
            success: true,
            gatewayReference: 'MAN-'.$order->order_code,
            qrisPayload: $dynamicPayload,
            qrisImageUrl: $creds['qris_image_url'] ?? null,
            rawResponse: [
                'mode' => 'manual_qris_admin_confirm',
                'dynamic_qris_generated' => $dynamicPayload !== null,
            ],
            isSimulated: false,
        );
    }

    /**
     * Convert a static EMVCo QRIS payload into a dynamic QRIS with exact IDR amount (Tag 54)
     * and recalculated CRC16-CCITT (polynomial 0x1021, initial value 0xFFFF).
     */
    public static function buildDynamicQris(string $staticQris, int $amountIdr): string
    {
        $qris = trim($staticQris);
        if ($qris === '' || $amountIdr <= 0) {
            return $qris;
        }

        // Strip trailing CRC16 tag (6304XXXX) if present
        $crcPos = strrpos($qris, '6304');
        if ($crcPos !== false && strlen($qris) - $crcPos === 8) {
            $qris = substr($qris, 0, $crcPos);
        }

        // Switch Point of Initiation Method from static (010211) to dynamic (010212)
        if (str_contains($qris, '010211')) {
            $qris = preg_replace('/010211/', '010212', $qris, 1) ?? $qris;
        }

        $amountStr = (string) $amountIdr;
        $tag54 = '54'.str_pad((string) strlen($amountStr), 2, '0', STR_PAD_LEFT).$amountStr;

        // Remove any existing Tag 54 before Tag 5802ID, then inject fresh Tag 54 right before 5802ID
        $parts = explode('5802ID', $qris, 2);
        if (count($parts) === 2) {
            $body = $parts[0].$tag54.'5802ID'.$parts[1];
        } else {
            $body = $qris.$tag54;
        }

        $payloadToSign = $body.'6304';

        return $payloadToSign.self::crc16Ccitt($payloadToSign);
    }

    public static function crc16Ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO
    {
        return new WebhookVerificationDTO(
            signatureValid: false,
            errorMessage: 'Manual QRIS does not accept external webhooks. Confirm payments via Admin Dashboard or Admin Telegram.',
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
