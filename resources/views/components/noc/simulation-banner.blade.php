@props(['router' => null])
@php
    $settings = app(\App\Services\Settings\NetworkSettingsService::class);
    $isMock = $settings->isSimulationMode();
    $isConnected = $router && ! $isMock && $router->status === 'connected';
    $isOffline = ! $isMock && ! $isConnected;
@endphp

<div class="relative" x-data="{ open: false }" @click.outside="open = false">
    @if ($isMock)
        <button
            type="button"
            @click="open = !open"
            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-[11px] font-semibold bg-amber-500/10 hover:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25 transition cursor-pointer"
        >
            <span class="relative flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-500"></span>
            </span>
            <span>Demo / Simulation Mode</span>
            <i data-lucide="chevron-down" class="w-3 h-3 opacity-70"></i>
        </button>

        <div
            x-show="open"
            x-transition
            class="absolute right-0 mt-2 w-80 rounded-2xl bg-white dark:bg-[#111827] border border-slate-200/80 dark:border-white/[0.08] shadow-xl p-4 z-50 space-y-3"
            style="display: none;"
        >
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-amber-700 dark:text-amber-300 flex items-center gap-1.5">
                    <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                    Demo / Simulation Mode
                </span>
                <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-700 dark:text-amber-300">MOCK</span>
            </div>
            <div class="space-y-1.5 text-[11px] font-mono text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-[#161F30] rounded-xl p-3 border border-slate-200/60 dark:border-white/[0.05]">
                <div class="flex justify-between gap-2"><span class="text-slate-400">Router:</span><strong class="text-right">Not Connected (Demo)</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-400">Monitoring:</span><strong>Simulated Data</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-400">Remote Actions:</span><strong>Dry-Run Only</strong></div>
            </div>
            <div class="flex flex-col gap-2">
                @can('settings.manage')
                    <form method="POST" action="{{ route('simulation.toggle') }}">
                        @csrf
                        <input type="hidden" name="enabled" value="0">
                        <button type="submit" class="noc-btn-primary w-full py-2 text-xs">
                            Switch to Production Mode (OFF)
                        </button>
                    </form>
                @endcan
                <a href="{{ route('router.index') }}" class="noc-btn-secondary w-full py-2 text-xs">
                    Configure MikroTik Router &rarr;
                </a>
            </div>
        </div>
    @elseif ($isOffline)
        <a
            href="{{ route('router.index') }}"
            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-[11px] font-semibold bg-slate-500/10 hover:bg-indigo-500/10 text-slate-700 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 border border-slate-300/60 dark:border-white/[0.09] transition"
        >
            <span class="h-2 w-2 rounded-full bg-slate-400"></span>
            <span>No Router Connected</span>
            <span class="hidden sm:inline opacity-50">·</span>
            <span class="hidden sm:inline font-semibold text-indigo-600 dark:text-indigo-400">Configure &rarr;</span>
        </a>
    @else
        <a
            href="{{ route('router.index') }}"
            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-[11px] font-semibold bg-emerald-500/10 hover:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25 transition"
        >
            <span class="relative flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
            </span>
            <span>MikroTik Live</span>
            <span class="hidden sm:inline font-mono text-[10px] opacity-80">· {{ $router?->vpn_ip ?: $router?->host }}</span>
        </a>
    @endif
</div>
