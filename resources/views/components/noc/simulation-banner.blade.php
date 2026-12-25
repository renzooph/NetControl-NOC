@props(['router' => null])
@php
    $isMock = $router ? $router->isMockMode() : (config('netcontrol.driver', 'mock') === 'mock');
    $isOffline = $router && ! $isMock && $router->status !== 'connected';
@endphp

@if ($isMock)
    <div class="bg-amber-500/10 border-b border-amber-500/25 px-4 lg:px-6 py-2 text-[11px] text-amber-800 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span class="font-semibold uppercase tracking-wider flex items-center gap-1.5">
                <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                Mock / Simulation Mode
            </span>
            <span class="font-mono">Router: <strong>Not Connected (Hardware Pending)</strong></span>
            <span class="font-mono">Connection: <strong>Simulation / Offline</strong></span>
            <span class="font-mono">Monitoring: <strong>Simulated Data</strong></span>
            <span class="font-mono">Hardware Remote Actions: <strong>Disabled (Dry-Run Only)</strong></span>
        </div>
        <a href="{{ route('router.index') }}" class="font-semibold underline hover:no-underline shrink-0">Configure MikroTik Connection &rarr;</a>
    </div>
@elseif ($isOffline)
    <div class="bg-rose-500/10 border-b border-rose-500/30 px-4 lg:px-6 py-2 text-[11px] text-rose-800 dark:text-rose-200 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span class="font-semibold uppercase tracking-wider flex items-center gap-1.5">
                <i data-lucide="wifi-off" class="w-3.5 h-3.5"></i>
                Router Unreachable
            </span>
            <span class="font-mono">Status: <strong>{{ strtoupper($router->status) }}</strong></span>
            <span class="font-mono">Remote Actions: <strong>Disabled</strong></span>
            @if ($router->last_error)
                <span class="font-mono truncate max-w-md">{{ $router->last_error }}</span>
            @endif
        </div>
        <a href="{{ route('router.index') }}" class="font-semibold underline hover:no-underline shrink-0">Inspect Connection &rarr;</a>
    </div>
@endif
