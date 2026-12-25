<?php

namespace App\Domain\Router\DTO;

readonly class RemoteActionResultDTO
{
    public function __construct(
        public bool $success,
        public bool $isSimulated,
        public string $status, // succeeded, simulated, failed, blocked
        public string $message,
        public string $verificationStatus = 'pending', // verified, pending, failed, not_applicable
        public ?string $verificationNotes = null,
        public array $payload = [],
    ) {}
}
