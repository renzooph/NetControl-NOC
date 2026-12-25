<?php

namespace App\Domain\Router\Contracts;

use App\Domain\Router\DTO\ConnectionTestResultDTO;
use App\Domain\Router\DTO\RemoteActionResultDTO;
use App\Domain\Router\DTO\RouterMetricsDTO;
use App\Domain\Router\DTO\RouterStatusDTO;
use App\Models\Router;

/**
 * RouterProvider Contract (Adapter Pattern).
 *
 * Strictly enforces an allowlist of operations — no arbitrary CLI execution
 * is permitted through this interface. Both MockRouterProvider and
 * MikroTikRouterProvider implement the exact same contract so switching
 * NETWORK_DRIVER=mock <-> mikrotik requires zero UI or business-logic changes.
 */
interface RouterProviderInterface
{
    public function driverName(): string;

    public function isSimulated(): bool;

    public function testConnection(Router $router): ConnectionTestResultDTO;

    public function getStatus(Router $router): RouterStatusDTO;

    public function getSystemMetrics(Router $router): RouterMetricsDTO;

    /** @return array<int, array<string, mixed>> */
    public function getInterfaces(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getDhcpLeases(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getArpTable(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getActiveConnections(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getQueues(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getWireGuardPeers(Router $router): array;

    /** @return array{reachable: bool, latency_ms: ?float, packet_loss_percent: float, target: string, is_simulated: bool} */
    public function probeInternet(Router $router, string $target = '1.1.1.1'): array;

    public function applyQueue(Router $router, array $queueSpec): RemoteActionResultDTO;

    public function removeQueue(Router $router, string $queueName): RemoteActionResultDTO;

    /** @param array<int, string> $addresses */
    public function suspendAddresses(Router $router, string $clientSlug, array $addresses): RemoteActionResultDTO;

    /** @param array<int, string> $addresses */
    public function restoreAddresses(Router $router, string $clientSlug, array $addresses): RemoteActionResultDTO;

    public function reboot(Router $router): RemoteActionResultDTO;

    /** @return array{success: bool, is_simulated: bool, format: string, content: string, message: string} */
    public function createSanitizedBackup(Router $router): array;
}
