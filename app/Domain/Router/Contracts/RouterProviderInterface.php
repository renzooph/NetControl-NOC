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
 * MikroTikRouterProvider implement the exact same contract.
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

    // =========================================================================
    // HOTSPOT PROFILES (RouterOS v7 /ip/hotspot/user/profile)
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    public function getHotspotProfiles(Router $router): array;

    public function syncHotspotProfile(Router $router, array $profileSpec): RemoteActionResultDTO;

    public function deleteHotspotProfile(Router $router, string $profileIdOrName): RemoteActionResultDTO;

    // =========================================================================
    // HOTSPOT USERS (RouterOS v7 /ip/hotspot/user — .id based mutations)
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    public function getHotspotUsers(Router $router): array;

    public function createHotspotUser(Router $router, array $userSpec): RemoteActionResultDTO;

    public function updateHotspotUser(Router $router, string $mikrotikId, array $userSpec): RemoteActionResultDTO;

    public function setHotspotUserDisabled(Router $router, string $mikrotikId, bool $disabled): RemoteActionResultDTO;

    public function deleteHotspotUser(Router $router, string $mikrotikId): RemoteActionResultDTO;

    public function resetHotspotUserCounters(Router $router, string $mikrotikId): RemoteActionResultDTO;

    // =========================================================================
    // HOTSPOT ACTIVE USERS, HOSTS, IP BINDINGS & WALLED GARDEN
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    public function getHotspotActiveUsers(Router $router): array;

    public function kickHotspotActiveUser(Router $router, string $activeId): RemoteActionResultDTO;

    /** @return array<int, array<string, mixed>> */
    public function getHotspotHosts(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getHotspotIpBindings(Router $router): array;

    public function createHotspotIpBinding(Router $router, string $macAddress, string $type = 'bypassed', ?string $ipAddress = null, ?string $comment = null): RemoteActionResultDTO;

    public function removeHotspotIpBinding(Router $router, string $bindingId): RemoteActionResultDTO;

    /** @return array<int, array<string, mixed>> */
    public function getWalledGardenEntries(Router $router): array;

    public function syncWalledGardenDomain(Router $router, string $domain, string $action = 'allow', ?string $comment = null): RemoteActionResultDTO;

    public function removeWalledGardenEntry(Router $router, string $entryId): RemoteActionResultDTO;

    // =========================================================================
    // PPPoE SECRETS (RT/RW Net Monthly Subscriptions)
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    public function getPppSecrets(Router $router): array;

    /** @return array<int, array<string, mixed>> */
    public function getPppActiveConnections(Router $router): array;

    public function syncPppSecret(Router $router, array $secretSpec, ?string $mikrotikId = null): RemoteActionResultDTO;

    public function setPppSecretDisabled(Router $router, string $mikrotikId, bool $disabled): RemoteActionResultDTO;
}
