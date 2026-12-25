<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign In' }} — NetControl NOC</title>
    <script>
        (function() {
            const theme = localStorage.getItem('noc-theme') || 'dark';
            if (theme === 'dark') document.documentElement.classList.add('dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8 bg-slate-100 dark:bg-slate-950">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
        <div class="flex items-center justify-center gap-2.5 mb-6">
            <div class="h-9 w-9 rounded-lg bg-slate-900 dark:bg-sky-600 text-white flex items-center justify-center border border-slate-700 dark:border-sky-500">
                <i data-lucide="network" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="text-lg font-bold tracking-tight text-slate-900 dark:text-white leading-none">NetControl NOC</div>
                <div class="text-[11px] font-mono uppercase tracking-wider text-slate-500 dark:text-slate-400 mt-0.5">Centralized Network Management</div>
            </div>
        </div>

        <div class="noc-card p-6 sm:p-8">
            {{ $slot }}
        </div>

        <div class="mt-4 text-center text-[11px] text-slate-500 dark:text-slate-400 font-mono">
            Driver: <span class="uppercase font-semibold">{{ config('netcontrol.driver', 'mock') }}</span> · Private VPN Management Architecture
        </div>
    </div>
</body>
</html>
