<?php

namespace App\Services\RouterOS;

use App\Domain\Router\Contracts\RouterProviderInterface;
use App\Models\Router;
use App\Services\Settings\NetworkSettingsService;

class RouterProviderManager
{
    public function __construct(
        protected MockRouterProvider $mockProvider,
        protected MikroTikRouterProvider $mikrotikProvider,
        protected NetworkSettingsService $settings,
    ) {}

    public function forRouter(?Router $router = null): RouterProviderInterface
    {
        if ($router && $router->driver) {
            return match ($router->driver) {
                'mikrotik' => $this->mikrotikProvider,
                default => $this->mockProvider,
            };
        }

        return $this->settings->isSimulationMode()
            ? $this->mockProvider
            : $this->mikrotikProvider;
    }

    public function activeDriver(?Router $router = null): string
    {
        return $this->forRouter($router)->driverName();
    }

    public function isSimulationActive(?Router $router = null): bool
    {
        if (! $this->settings->isSimulationMode()) {
            return false;
        }

        return $router ? $router->isMockMode() : true;
    }

    public function primaryRouter(): ?Router
    {
        return Router::query()->where('is_primary', true)->first()
            ?? Router::query()->first();
    }

    public function hasConnectedHardwareRouter(?Router $router = null): bool
    {
        $router = $router ?? $this->primaryRouter();
        if (! $router || $this->isSimulationActive($router)) {
            return false;
        }

        return $router->status === 'connected';
    }
}
