<?php

namespace App\Domain\Router\DTO;

readonly class RouterMetricsDTO
{
    public function __construct(
        public float $cpuLoadPercent,
        public int $memoryUsedBytes,
        public int $memoryTotalBytes,
        public float $memoryUsedPercent,
        public int $uptimeSeconds,
        public ?float $temperatureC,
        public int $activeConnections,
        public bool $isSimulated,
    ) {}
}
