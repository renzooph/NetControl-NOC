<?php

namespace App\Domain\Router\DTO;

readonly class ConnectionTestResultDTO
{
    public function __construct(
        public bool $success,
        public bool $isSimulated,
        public string $driver,
        public string $status,
        public string $message,
        public ?float $latencyMs = null,
        public ?string $identity = null,
        public ?string $rosVersion = null,
        public array $checks = [],
    ) {}

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'is_simulated' => $this->isSimulated,
            'driver' => $this->driver,
            'status' => $this->status,
            'message' => $this->message,
            'latency_ms' => $this->latencyMs,
            'identity' => $this->identity,
            'ros_version' => $this->rosVersion,
            'checks' => $this->checks,
        ];
    }
}
