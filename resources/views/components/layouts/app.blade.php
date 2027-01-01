@props(['title' => 'Overview'])
@php
    $primaryRouter = \App\Models\Router::query()->where('is_primary', true)->first() ?? \App\Models\Router::query()->first();
    $isMock = $primaryRouter ? $primaryRouter->isMockMode() : (config('netcontrol.driver', 'mock') === 'mock');
    $routerConnected = $primaryRouter && ! $isMock && $primaryRouter->status === 'connected';
    $activeAlertCount = \App\Models\Alert::query()->where('status', 'active')->count();
    $unknownDeviceCount = \App\Models\ClientDevice::query()->where('is_known', false)->count();
    $user = auth()->user();
    $initials = collect(explode(' ', trim((string) ($user?->name ?? 'NA'))))
        ->filter()
        ->map(fn ($p) => strtoupper(substr($p, 0, 1)))
        ->take(2)
        ->implode('');
    $nowWib = \App\Support\Formatters::jakartaTime(now(), 'd M Y · H:i');
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — TRINET NOC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        (function() {
            const theme = localStorage.getItem('noc-theme') || 'light';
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
            class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
            style="display: none;"
        ></div>

        {{-- Refined Modern Sidebar --}}
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 w-[264px] shrink-0 bg-white/95 dark:bg-[#0F1624]/95 backdrop-blur-xl border-r border-slate-200/70 dark:border-white/[0.06] flex flex-col transition-transform duration-200 ease-out lg:static"
        >
            {{-- Compact TRINET Brand Header --}}
            <div class="h-16 px-5 flex items-center justify-between border-b border-slate-200/70 dark:border-white/[0.06]">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 group">
                    <div class="h-9 w-9 rounded-xl bg-[#0F172A] dark:bg-sky-600 text-white flex items-center justify-center font-extrabold text-sm shadow-sm group-hover:scale-105 transition-transform">
                        T
                    </div>
                    <div>
                        <div class="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white leading-none">TRINET</div>
                        <div class="text-[10px] font-mono uppercase tracking-wider text-sky-600 dark:text-sky-400 font-semibold mt-1">NOC Controller</div>
                    </div>
                </a>
                <button @click="sidebarOpen = false" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-slate-800 dark:hover:text-white">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            {{-- Navigation Links --}}
            <nav class="flex-1 overflow-y-auto px-3.5 py-5 space-y-6 text-[13px]">
                @if ($user && $user->hasPermission('dashboard.view'))
                    <div>
                        @php $dashActive = request()->routeIs('dashboard'); @endphp
                        <a href="{{ route('dashboard') }}"
                           class="relative flex items-center gap-3 px-3 py-2.5 rounded-xl font-semibold transition-all {{ $dashActive ? 'bg-indigo-50/90 dark:bg-indigo-500/12 text-indigo-700 dark:text-indigo-300 shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-100/80 dark:hover:bg-white/[0.04]' }}">
                            @if ($dashActive)
                                <span class="absolute left-0 top-2 bottom-2 w-1 rounded-r-full bg-gradient-to-b from-indigo-500 to-blue-500"></span>
                            @endif
                            <i data-lucide="layout-dashboard" class="w-4 h-4 shrink-0 {{ $dashActive ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 dark:text-slate-500' }}"></i>
                            <span>Overview</span>
                        </a>
                    </div>
                @endif

                @php
                    $pendingFulfillCount = \App\Models\VoucherOrder::query()->where('payment_status', 'paid')->where('fulfillment_status', '!=', 'fulfilled')->count();
                    $dueFamilyCount = \App\Models\FamilyMember::query()->whereIn('status', ['due_soon', 'grace_period', 'isolated'])->count();
                    $sections = [
                        'KELUARGA & HOTSPOT' => [
                            ['route' => 'family.index', 'label' => 'Member Keluarga', 'icon' => 'home', 'badge' => $dueFamilyCount > 0 ? $dueFamilyCount : null, 'badgeColor' => 'amber', 'perm' => 'billing.manage'],
                            ['route' => 'hotspot.dashboard', 'label' => 'Dashboard Voucher', 'icon' => 'wifi', 'badge' => null, 'perm' => 'hotspot.view'],
                            ['route' => 'pos.index', 'label' => 'Kasir / POS', 'icon' => 'shopping-bag', 'badge' => null, 'perm' => 'voucher.sell'],
                            ['route' => 'hotspot.packages', 'label' => 'Paket Voucher', 'icon' => 'layers', 'badge' => null, 'perm' => 'voucher.view'],
                            ['route' => 'hotspot.generate', 'label' => 'Generate & Custom Kode', 'icon' => 'sparkles', 'badge' => null, 'perm' => 'voucher.generate'],
                            ['route' => 'hotspot.vouchers', 'label' => 'Semua Voucher', 'icon' => 'ticket', 'badge' => null, 'perm' => 'voucher.view'],
                            ['route' => 'hotspot.active', 'label' => 'Active Users & Hosts', 'icon' => 'radio', 'badge' => null, 'perm' => 'hotspot.view'],
                            ['route' => 'hotspot.sales', 'label' => 'Riwayat Penjualan', 'icon' => 'receipt', 'badge' => null, 'perm' => 'voucher.view'],
                            ['route' => 'hotspot.resellers', 'label' => 'Reseller & Wallet', 'icon' => 'store', 'badge' => null, 'perm' => 'reseller.manage'],
                            ['route' => 'reseller.portal', 'label' => 'Portal Reseller Saya', 'icon' => 'wallet', 'badge' => null, 'perm' => 'voucher.sell', 'roleOnly' => 'reseller'],
                            ['route' => 'hotspot.qris-orders', 'label' => 'QRIS Orders', 'icon' => 'qr-code', 'badge' => $pendingFulfillCount > 0 ? $pendingFulfillCount : null, 'badgeColor' => 'amber', 'perm' => 'payment.view'],
                            ['route' => 'hotspot.portal', 'label' => 'Captive Portal', 'icon' => 'globe', 'badge' => null, 'perm' => 'router.manage'],
                            ['route' => 'hotspot.settings', 'label' => 'Hotspot & Walled Garden', 'icon' => 'wrench', 'badge' => null, 'perm' => 'router.manage'],
                        ],
                        'BILLING & KEUANGAN' => [
                            ['route' => 'billing.index', 'label' => 'PPPoE & Billing Lain', 'icon' => 'credit-card', 'badge' => null, 'perm' => 'billing.manage'],
                            ['route' => 'finance.index', 'label' => 'Keuangan & Profit', 'icon' => 'trending-up', 'badge' => null, 'perm' => 'reports.view'],
                            ['route' => 'telegram.index', 'label' => 'Telegram Bot', 'icon' => 'send', 'badge' => null, 'perm' => 'settings.manage'],
                            ['route' => 'notifications.index', 'label' => 'Notifikasi', 'icon' => 'message-square', 'badge' => null, 'perm' => 'settings.manage'],
                        ],
                        'NETWORK & QoS' => [
                            ['route' => 'qos.index', 'label' => 'QoS & Anti-Lag CAKE', 'icon' => 'zap', 'badge' => null, 'perm' => 'bandwidth.view'],
                            ['route' => 'clients.index', 'label' => 'Clients', 'icon' => 'users', 'badge' => null, 'perm' => 'clients.view'],
                            ['route' => 'devices.index', 'label' => 'Devices', 'icon' => 'hard-drive', 'badge' => $unknownDeviceCount > 0 ? $unknownDeviceCount : null, 'badgeColor' => 'amber', 'perm' => 'devices.view'],
                            ['route' => 'bandwidth.index', 'label' => 'Bandwidth Policies', 'icon' => 'gauge', 'badge' => null, 'perm' => 'bandwidth.view'],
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
                            ['route' => 'settings.payment-gateways', 'label' => 'Payment Gateways', 'icon' => 'landmark', 'badge' => null, 'perm' => 'settings.manage'],
                            ['route' => 'settings.index', 'label' => 'Settings', 'icon' => 'sliders-horizontal', 'badge' => null, 'perm' => 'settings.manage'],
                            ['route' => 'audit-logs.index', 'label' => 'Audit Logs', 'icon' => 'file-clock', 'badge' => null, 'perm' => 'audit.view'],
                        ],
                    ];
                @endphp

                @foreach ($sections as $groupTitle => $items)
                    @php
                        $visibleItems = collect($items)->filter(function ($i) use ($user) {
                            if (! $user || ! $user->hasPermission($i['perm'])) {
                                return false;
                            }
                            if (! empty($i['roleOnly']) && ! $user->hasRole($i['roleOnly'])) {
                                return false;
                            }
                            return true;
                        });
                    @endphp
                    @if ($visibleItems->isNotEmpty())
                        <div>
                            <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                {{ $groupTitle }}
                            </div>
                            <div class="space-y-1">
                                @foreach ($visibleItems as $item)
                                    @php $active = request()->routeIs($item['route']); @endphp
                                    <a href="{{ route($item['route']) }}"
                                       class="relative flex items-center justify-between gap-2 px-3 py-2 rounded-xl font-medium transition-all {{ $active ? 'bg-indigo-50/90 dark:bg-indigo-500/12 text-indigo-700 dark:text-indigo-300 font-semibold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-100/80 dark:hover:bg-white/[0.04]' }}">
                                        @if ($active)
                                            <span class="absolute left-0 top-2 bottom-2 w-1 rounded-r-full bg-gradient-to-b from-indigo-500 to-blue-500"></span>
                                        @endif
                                        <span class="flex items-center gap-3 min-w-0">
                                            <i data-lucide="{{ $item['icon'] }}" class="w-4 h-4 shrink-0 {{ $active ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 dark:text-slate-500' }}"></i>
                                            <span class="truncate">{{ $item['label'] }}</span>
                                        </span>
                                        @if ($item['badge'])
                                            <span class="px-2 py-0.5 text-[10px] font-mono font-semibold tabular-nums rounded-full {{ ($item['badgeColor'] ?? 'rose') === 'rose' ? 'bg-rose-500/12 text-rose-600 dark:text-rose-400 ring-1 ring-rose-500/20' : 'bg-amber-500/12 text-amber-700 dark:text-amber-400 ring-1 ring-amber-500/20' }}">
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

            {{-- Bottom User Profile Card --}}
            <div class="p-3.5 border-t border-slate-200/60 dark:border-white/[0.06]">
                <div class="p-2.5 rounded-xl bg-slate-50/90 dark:bg-[#161F30]/90 border border-slate-200/70 dark:border-white/[0.06] flex items-center justify-between gap-2.5">
                    <a href="{{ route('profile.security') }}" title="Profile, 2FA & Active Sessions" class="flex items-center gap-2.5 min-w-0 group">
                        <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-indigo-500 via-violet-500 to-sky-500 text-white text-xs font-bold flex items-center justify-center shrink-0 shadow-xs">
                            {{ $initials }}
                        </div>
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-white group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition truncate">{{ $user?->name }}</div>
                            <span class="inline-flex items-center gap-1 text-[10px] font-medium text-indigo-600 dark:text-indigo-400 truncate">
                                {{ $user?->primaryRoleName() }}
                                @if ($user?->hasTwoFactorEnabled())
                                    <i data-lucide="shield-check" class="w-3 h-3 text-emerald-500 shrink-0"></i>
                                @endif
                            </span>
                        </div>
                    </a>
                    <div class="flex items-center gap-1 shrink-0">
                        <button
                            type="button"
                            @click="toggleTheme()"
                            title="Toggle Light / Dark Theme"
                            class="h-7 w-7 rounded-lg text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-white dark:hover:bg-white/[0.06] flex items-center justify-center transition cursor-pointer"
                        >
                            <i data-lucide="sun" x-show="dark" class="w-3.5 h-3.5" style="display: none;"></i>
                            <i data-lucide="moon" x-show="!dark" class="w-3.5 h-3.5"></i>
                        </button>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" title="Sign Out" class="h-7 w-7 rounded-lg text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 flex items-center justify-center transition cursor-pointer">
                                <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>

        {{-- Main Workspace Column --}}
        <div class="flex-1 flex flex-col min-w-0">
            {{-- Sleek Decluttered Top Header Bar --}}
            <header class="sticky top-0 z-30 h-16 bg-white/80 dark:bg-[#0B101B]/80 backdrop-blur-xl border-b border-slate-200/70 dark:border-white/[0.06] px-4 lg:px-8 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button @click="sidebarOpen = true" class="lg:hidden h-9 w-9 rounded-xl border border-slate-200 dark:border-white/[0.08] bg-white dark:bg-[#111827] flex items-center justify-center text-slate-600 dark:text-slate-300">
                        <i data-lucide="menu" class="w-4 h-4"></i>
                    </button>
                    <h1 class="text-[15px] font-bold tracking-tight text-slate-900 dark:text-white truncate">{{ $title }}</h1>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    {{-- Compact Interactive Simulation / Live Status Pill --}}
                    <x-noc.simulation-banner :router="$primaryRouter" />

                    <div class="hidden xl:flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100/80 dark:bg-white/[0.04] border border-slate-200/70 dark:border-white/[0.06] text-[11px] font-mono tabular-nums text-slate-500 dark:text-slate-400">
                        <i data-lucide="clock" class="w-3.5 h-3.5 text-slate-400"></i>
                        <span>{{ $nowWib }}</span>
                    </div>
                </div>
            </header>

            {{-- Main Content Canvas --}}
            <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-[1640px] w-full mx-auto">
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Sleek Floating Toast --}}
    <div
        x-show="toast !== null"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-2"
        class="fixed bottom-5 right-5 z-50 max-w-sm rounded-2xl border px-4 py-3.5 text-xs font-semibold shadow-xl backdrop-blur-xl"
        :class="{
            'bg-emerald-950/95 border-emerald-500/40 text-emerald-100': toast?.type === 'success',
            'bg-rose-950/95 border-rose-500/40 text-rose-100': toast?.type === 'error',
            'bg-amber-950/95 border-amber-500/40 text-amber-100': toast?.type === 'warning',
            'bg-slate-900/95 border-white/15 text-slate-100': !toast?.type || toast?.type === 'info'
        }"
        style="display: none;"
    >
        <div class="flex items-center gap-2.5">
            <span class="h-2 w-2 rounded-full shrink-0"
                  :class="{
                      'bg-emerald-400': toast?.type === 'success',
                      'bg-rose-400': toast?.type === 'error',
                      'bg-amber-400': toast?.type === 'warning',
                      'bg-sky-400': !toast?.type || toast?.type === 'info'
                  }"></span>
            <span x-text="toast?.message"></span>
        </div>
    </div>

    @livewireScripts
</body>
</html>
