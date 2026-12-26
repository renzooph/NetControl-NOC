<?php

namespace App\Domain\Payment\Contracts;

use App\Domain\Payment\DTO\CreateInvoiceResultDTO;
use App\Domain\Payment\DTO\WebhookVerificationDTO;
use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    public function providerKey(): string;

    public function displayName(): string;

    /**
     * Returns true ONLY if all required live/sandbox credentials are present and valid.
     */
    public function isConfigured(PaymentGateway $gateway): bool;

    public function createQrisInvoice(PaymentGateway $gateway, VoucherOrder $order): CreateInvoiceResultDTO;

    public function verifyWebhook(PaymentGateway $gateway, Request $request): WebhookVerificationDTO;

    /**
     * Server-to-server payment verification against gateway API when supported.
     *
     * @return array{verified: bool, status: string, amount_idr: ?int, message: string}
     */
    public function queryTransactionStatus(PaymentGateway $gateway, VoucherOrder $order): array;
}
