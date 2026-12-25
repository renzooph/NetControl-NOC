<?php

namespace App\Services\RouterOS;

use App\Domain\Router\Contracts\RouterProviderInterface;
use App\Models\Router;

class RouterProviderManager
{
    public function __construct(
        protected MockRouterProvider $mockProvider,
        protected MikroTikRouterProvider $mikrotikProvider,
    ) {}

    public function forRouter(?Router $router = null): RouterProviderInterface
    {
        $driver = $router?->driver ?: config('netcontrol.driver', 'mock');

        return match ($driver) {
            'mikrotik' => $this->mikrotikProvider,
            default => $this->mockProvider,
        };
    }

    public function activeDriver(?Router $router = null): string
    {
        return $this->forRouter($router)->driverName();
    }

    public function primaryRouter(): ?Router
    {
        return Router::query()->where('is_primary', true)->first()
            ?? Router::query()->first();
    }
}
