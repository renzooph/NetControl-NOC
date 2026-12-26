<?php

namespace App\Domain\Payment\DTO;

readonly class CreateInvoiceResultDTO
{
    public function __construct(
        public bool $success,
        public ?string $gatewayReference = null,
        public ?string $qrisPayload = null,
        public ?string $qrisImageUrl = null,
        public array $rawResponse = [],
        public ?string $errorMessage = null,
        public bool $isSimulated = false,
    ) {}
}
