<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign In' }} — NetControl NOC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        (function() {
            const theme = localStorage.getItem('noc-theme') || 'dark';
            if (theme === 'dark') document.documentElement.classList.add('dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    class="min-h-full relative overflow-hidden flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8"
    x-data="{
        dark: document.documentElement.classList.contains('dark'),
        toggleTheme() {
            this.dark = !this.dark;
            document.documentElement.classList.toggle('dark', this.dark);
            localStorage.setItem('noc-theme', this.dark ? 'dark' : 'light');
        }
    }"
>
    {{-- Subtle Radial Mesh Gradient Background --}}
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute -top-40 -left-32 h-[28rem] w-[28rem] rounded-full bg-indigo-500/20 dark:bg-indigo-600/20 blur-3xl"></div>
        <div class="absolute top-1/3 -right-32 h-[26rem] w-[26rem] rounded-full bg-sky-500/18 dark:bg-sky-500/15 blur-3xl"></div>
        <div class="absolute -bottom-40 left-1/3 h-[24rem] w-[24rem] rounded-full bg-violet-500/15 dark:bg-violet-600/15 blur-3xl"></div>
    </div>

    {{-- Top-right Theme Toggle --}}
    <div class="fixed top-5 right-5 z-20">
        <button
            type="button"
            @click="toggleTheme()"
            title="Toggle Light / Dark Theme"
            class="h-9 w-9 rounded-xl bg-white/80 dark:bg-[#111827]/80 backdrop-blur-md border border-slate-200/80 dark:border-white/[0.09] text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 flex items-center justify-center shadow-xs transition cursor-pointer"
        >
            <i data-lucide="sun" x-show="dark" class="w-4 h-4" style="display: none;"></i>
            <i data-lucide="moon" x-show="!dark" class="w-4 h-4"></i>
        </button>
    </div>

    <div class="sm:mx-auto sm:w-full sm:max-w-[430px] relative z-10">
        {{-- Brand Header --}}
        <div class="flex flex-col items-center text-center mb-7">
            <div class="h-12 w-12 rounded-2xl bg-gradient-to-br from-indigo-600 to-blue-600 text-white flex items-center justify-center shadow-lg shadow-indigo-600/25 ring-1 ring-white/20 mb-3.5">
                <i data-lucide="network" class="w-6 h-6"></i>
            </div>
            <div class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">NetControl NOC</div>
            <div class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-1">Centralized Home Network Operations Center</div>
        </div>

        {{-- Glassmorphic Auth Card --}}
        <div class="rounded-2xl bg-white/85 dark:bg-[#111827]/85 backdrop-blur-xl border border-slate-200/80 dark:border-white/[0.08] shadow-[0_20px_50px_rgba(15,23,42,0.08)] dark:shadow-[0_20px_60px_rgba(0,0,0,0.45)] p-7 sm:p-8">
            {{ $slot }}
        </div>

        <div class="mt-5 flex items-center justify-center gap-2 text-[11px] font-mono text-slate-500 dark:text-slate-400">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/70 dark:bg-white/[0.04] border border-slate-200/70 dark:border-white/[0.07]">
                <span class="h-1.5 w-1.5 rounded-full {{ config('netcontrol.driver', 'mock') === 'mock' ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
                DRIVER: <strong class="uppercase text-slate-700 dark:text-slate-200">{{ config('netcontrol.driver', 'mock') }}</strong>
            </span>
            <span>·</span>
            <span>WireGuard Private VPN</span>
        </div>
    </div>
</body>
</html>
