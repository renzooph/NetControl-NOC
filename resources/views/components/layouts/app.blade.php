@props(['title' => 'Overview'])
@php
    $primaryRouter = \App\Models\Router::query()->where('is_primary', true)->first() ?? \App\Models\Router::query()->first();
    $isMock = $primaryRouter ? $primaryRouter->isMockMode() : (config('netcontrol.driver', 'mock') === 'mock');
    $routerConnected = $primaryRouter && ! $isMock && $primaryRouter->status === 'connected';
    $activeAlertCount = \App\Models\Alert::query()->where('status', 'active')->count();
    $unknownDeviceCount = \App\Models\ClientDevice::query()->where('is_known', false)->count();
    $user = auth()->user();
    $nowWib = \App\Support\Formatters::jakartaTime(now(), 'd M Y H:i');
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — NetControl NOC</title>
    <script>
        (function() {
            const theme = localStorage.getItem('noc-theme') || 'dark';
            if (theme === 'dark') document.documentElement.classList.add('dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body
    class="h-full overflow-x-hidden"
    x-data="{
        sidebarOpen: false,
        dark: document.documentElement.classList.contains('dark'),
        toast: null,
        toggleTheme() {
            this.dark = !this.dark;
            document.documentElement.classList.toggle('dark', this.dark);
            localStorage.setItem('noc-theme', this.dark ? 'dark' : 'light');
            window.dispatchEvent(new CustomEvent('noc-theme-changed', { detail: { dark: this.dark } }));
        },
        showToast(message, type = 'info') {
            this.toast = { message, type };
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => this.toast = null, 4500);
        }
    }"
    x-on:noc-toast.window="showToast($event.detail.message || $event.detail[0]?.message || 'Action completed', $event.detail.type || $event.detail[0]?.type || 'info')"
>
    <div class="min-h-full flex">
        {{-- Mobile Sidebar Overlay --}}
        <div
            x-show="sidebarOpen"
            x-transition.opacity
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-slate-950/70 backdrop-blur-xs lg:hidden"
            style="display: none;"
        ></div>

        {{-- Sidebar Navigation (Exact Section 10 Structure) --}}
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 w-64 shrink-0 bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 flex flex-col transition-transform duration-200 ease-out lg:static"
        >
            {{-- Brand --}}
            <div class="h-14 px-4 flex items-center justify-between border-b border-slate-200 dark:border-slate-800">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <div class="h-8 w-8 rounded-md bg-slate-900 dark:bg-sky-600 text-white flex items-center justify-center">
                        <i data-lucide="network" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <div class="text-sm font-bold tracking-tight text-slate-900 dark:text-white leading-none">NetControl NOC</div>
                        <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 mt-0.5">v1.0 · {{ $isMock ? 'SIMULATION' : 'MIKROTIK' }}</div>
                    </div>
                </a>
                <button @click="sidebarOpen = false" class="lg:hidden p-1 rounded text-slate-500 hover:text-slate-800 dark:hover:text-white">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            {{-- Nav Links --}}
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 text-xs">
                <div>
                    <a href="{{ route('dashboard') }}"
                       class="flex items-center gap-2.5 px-2.5 py-2 rounded-md font-medium transition {{ request()->routeIs('dashboard') ? 'bg-sky-500/10 text-sky-700 dark:text-sky-400 border border-sky-500/20' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800/70' }}">
                        <i data-lucide="layout-dashboard" class="w-4 h-4 shrink-0"></i>
                        <span>Overview</span>
                    </a>
                </div>

                @php
                    $sections = [
                        'NETWORK' => [
                            ['route' => 'clients.index', 'label' => 'Clients', 'icon' => 'users', 'badge' => null, 'perm' => 'clients.view'],
                            ['route' => 'devices.index', 'label' => 'Devices', 'icon' => 'hard-drive', 'badge' => $unknownDeviceCount > 0 ? $unknownDeviceCount : null, 'badgeColor' => 'amber', 'perm' => 'devices.view'],
                            ['route' => 'bandwidth.index', 'label' => 'Bandwidth', 'icon' => 'gauge', 'badge' => null, 'perm' => 'bandwidth.view'],
                            ['route' => 'topology.index', 'label' => 'Network Topology', 'icon' => 'git-fork', 'badge' => null, 'perm' => 'devices.view'],
                        ],
                        'MONITORING' => [
                            ['route' => 'traffic.index', 'label' => 'Live Traffic', 'icon' => 'activity', 'badge' => null, 'perm' => 'monitoring.view'],
                            ['route' => 'analytics.index', 'label' => 'Analytics', 'icon' => 'bar-chart-3', 'badge' => null, 'perm' => 'analytics.view'],
                            ['route' => 'alerts.index', 'label' => 'Alerts', 'icon' => 'bell-ring', 'badge' => $activeAlertCount > 0 ? $activeAlertCount : null, 'badgeColor' => 'rose', 'perm' => 'alerts.view'],
                            ['route' => 'events.index', 'label' => 'Events', 'icon' => 'list-tree', 'badge' => null, 'perm' => 'monitoring.view'],
                        ],
                        'MANAGEMENT' => [
                            ['route' => 'router.index', 'label' => 'Router Management', 'icon' => 'router', 'badge' => null, 'perm' => 'router.view'],
                            ['route' => 'remote-actions.index', 'label' => 'Remote Actions', 'icon' => 'terminal-square', 'badge' => null, 'perm' => 'router.view'],
                            ['route' => 'backups.index', 'label' => 'Backups', 'icon' => 'archive', 'badge' => null, 'perm' => 'backups.view'],
                        ],
                        'SYSTEM' => [
                            ['route' => 'users.index', 'label' => 'Users & Roles', 'icon' => 'shield', 'badge' => null, 'perm' => 'users.manage'],
                            ['route' => 'settings.index', 'label' => 'Settings', 'icon' => 'sliders-horizontal', 'badge' => null, 'perm' => 'settings.manage'],
                            ['route' => 'audit-logs.index', 'label' => 'Audit Logs', 'icon' => 'file-clock', 'badge' => null, 'perm' => 'audit.view'],
                        ],
                    ];
                @endphp

                @foreach ($sections as $groupTitle => $items)
                    @php
                        $visibleItems = collect($items)->filter(fn ($i) => $user && $user->hasPermission($i['perm']));
                    @endphp
                    @if ($visibleItems->isNotEmpty())
                        <div>
                            <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-widest text-slate-400 dark:text-slate-500">
                                {{ $groupTitle }}
                            </div>
                            <div class="space-y-0.5">
                                @foreach ($visibleItems as $item)
                                    @php $active = request()->routeIs($item['route']); @endphp
                                    <a href="{{ route($item['route']) }}"
                                       class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-md font-medium transition {{ $active ? 'bg-sky-500/10 text-sky-700 dark:text-sky-400 border border-sky-500/20' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800/70' }}">
                                        <span class="flex items-center gap-2.5 min-w-0">
                                            <i data-lucide="{{ $item['icon'] }}" class="w-4 h-4 shrink-0"></i>
                                            <span class="truncate">{{ $item['label'] }}</span>
                                        </span>
                                        @if ($item['badge'])
                                            <span class="px-1.5 py-0.5 text-[10px] font-mono font-semibold rounded-full {{ ($item['badgeColor'] ?? 'rose') === 'rose' ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400' : 'bg-amber-500/15 text-amber-600 dark:text-amber-400' }}">
                                                {{ $item['badge'] }}
                                            </span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </nav>

            {{-- User Footer --}}
            <div class="p-3 border-t border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-900 dark:text-white truncate">{{ $user?->name }}</div>
                        <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 truncate">{{ $user?->primaryRoleName() }}</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" title="Sign Out" class="p-1.5 rounded-md text-slate-500 hover:text-rose-600 hover:bg-rose-500/10 transition cursor-pointer">
                            <i data-lucide="log-out" class="w-4 h-4"></i>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Main Column --}}
        <div class="flex-1 flex flex-col min-w-0">
            {{-- Top Status Header --}}
            <header class="sticky top-0 z-30 h-14 bg-white/95 dark:bg-slate-900/95 backdrop-blur border-b border-slate-200 dark:border-slate-800 px-4 lg:px-6 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button @click="sidebarOpen = true" class="lg:hidden p-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                        <i data-lucide="menu" class="w-4 h-4"></i>
                    </button>
                    <h1 class="text-sm font-semibold text-slate-900 dark:text-white truncate">{{ $title }}</h1>
                    <span class="hidden sm:inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold border {{ $isMock ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30' : ($routerConnected ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' : 'bg-rose-500/10 text-rose-700 dark:text-rose-300 border-rose-500/30') }}">
                        <span class="h-1.5 w-1.5 rounded-full {{ $isMock ? 'bg-amber-500' : ($routerConnected ? 'bg-emerald-500' : 'bg-rose-500') }}"></span>
                        {{ $isMock ? 'SIMULATION MODE' : ($routerConnected ? 'MIKROTIK LIVE' : 'ROUTER OFFLINE') }}
                    </span>
                </div>

                <div class="flex items-center gap-2.5 shrink-0">
                    <span class="hidden md:inline text-[11px] font-mono text-slate-500 dark:text-slate-400">
                        {{ $nowWib }}
                    </span>

                    <button
                        type="button"
                        @click="toggleTheme()"
                        title="Toggle Light/Dark Mode"
                        class="p-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                    >
                        <i data-lucide="sun" x-show="dark" class="w-4 h-4" style="display: none;"></i>
                        <i data-lucide="moon" x-show="!dark" class="w-4 h-4"></i>
                    </button>
                </div>
            </header>

            {{-- Persistent Simulation / Offline Honesty Banner --}}
            <x-noc.simulation-banner :router="$primaryRouter" />

            {{-- Main Content --}}
            <main class="flex-1 p-4 lg:p-6 max-w-[1600px] w-full mx-auto">
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Toast Notification --}}
    <div
        x-show="toast !== null"
        x-transition
        class="fixed bottom-4 right-4 z-50 max-w-sm rounded-lg border px-4 py-3 text-xs font-medium shadow-lg"
        :class="{
            'bg-emerald-950 border-emerald-700 text-emerald-100': toast?.type === 'success',
            'bg-rose-950 border-rose-700 text-rose-100': toast?.type === 'error',
            'bg-amber-950 border-amber-700 text-amber-100': toast?.type === 'warning',
            'bg-slate-900 border-slate-700 text-slate-100': !toast?.type || toast?.type === 'info'
        }"
        style="display: none;"
    >
        <div class="flex items-center gap-2">
            <span x-text="toast?.message"></span>
        </div>
    </div>

    @livewireScripts
</body>
</html>
