<?php

namespace App\Domain\Router\DTO;

readonly class RouterStatusDTO
{
    public function __construct(
        public string $status,            // connected, simulated, unreachable, not_connected, vpn_down
        public bool $reachable,
        public bool $isSimulated,
        public bool $hardwareConnected,
        public bool $remoteActionsEnabled,
        public string $identity,
        public ?string $rosVersion = null,
        public ?string $boardName = null,
        public ?string $architecture = null,
        public int $uptimeSeconds = 0,
        public ?string $error = null,
        public ?string $failureLayer = null, // none, vpn, router, wan, internet, auth
    ) {}

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'reachable' => $this->reachable,
            'is_simulated' => $this->isSimulated,
            'hardware_connected' => $this->hardwareConnected,
            'remote_actions_enabled' => $this->remoteActionsEnabled,
            'identity' => $this->identity,
            'ros_version' => $this->rosVersion,
            'board_name' => $this->boardName,
            'architecture' => $this->architecture,
            'uptime_seconds' => $this->uptimeSeconds,
            'error' => $this->error,
            'failure_layer' => $this->failureLayer,
        ];
    }
}
