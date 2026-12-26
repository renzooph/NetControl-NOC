<?php

namespace App\Domain\Payment\DTO;

readonly class WebhookVerificationDTO
{
    public function __construct(
        public bool $signatureValid,
        public ?string $eventKey = null,
        public ?string $orderCode = null,
        public ?string $gatewayReference = null,
        public ?int $amountIdr = null,
        public string $currency = 'IDR',
        public ?string $merchantId = null,
        public string $normalizedStatus = 'unknown', // paid, pending, expired, failed, refunded, unknown
        public ?string $errorMessage = null,
        public array $rawData = [],
    ) {}
}
