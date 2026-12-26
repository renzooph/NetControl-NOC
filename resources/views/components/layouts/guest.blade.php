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
<body class="min-h-full relative overflow-hidden flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8">
    {{-- Subtle Ambient Mesh Background --}}
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute -top-44 -left-32 h-[28rem] w-[28rem] rounded-full bg-indigo-600/15 blur-3xl"></div>
        <div class="absolute bottom-0 -right-32 h-[26rem] w-[26rem] rounded-full bg-sky-500/12 blur-3xl"></div>
    </div>

    <div class="sm:mx-auto sm:w-full sm:max-w-[400px] relative z-10">
        {{-- Minimal Brand Mark --}}
        <div class="flex flex-col items-center text-center mb-7">
            <div class="h-11 w-11 rounded-2xl bg-gradient-to-br from-indigo-600 to-blue-600 text-white flex items-center justify-center shadow-lg shadow-indigo-600/25 ring-1 ring-white/15 mb-3">
                <i data-lucide="network" class="w-5 h-5"></i>
            </div>
            <div class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">NetControl NOC</div>
        </div>

        {{-- Centered Auth Card --}}
        <div class="rounded-2xl bg-white/90 dark:bg-[#111827]/90 backdrop-blur-xl border border-slate-200/80 dark:border-white/[0.08] shadow-[0_20px_50px_rgba(15,23,42,0.08)] dark:shadow-[0_20px_60px_rgba(0,0,0,0.45)] p-7">
            {{ $slot }}
        </div>
    </div>
</body>
</html>
