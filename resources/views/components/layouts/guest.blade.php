<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign In' }} — TRINET NOC</title>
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
</head>
<body class="min-h-full bg-[#F8FAFC] dark:bg-[#0B101B] relative overflow-hidden flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-[400px] relative z-10">
        {{-- Minimal TRINET Brand Mark --}}
        <div class="flex flex-col items-center text-center mb-7">
            <div class="h-11 w-11 rounded-2xl bg-[#0F172A] dark:bg-sky-600 text-white font-extrabold text-lg flex items-center justify-center shadow-sm mb-3">
                T
            </div>
            <div class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">TRINET NOC</div>
        </div>

        {{-- Centered Auth Card --}}
        <div class="rounded-2xl bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/[0.08] shadow-sm p-7">
            {{ $slot }}
        </div>
    </div>
</body>
</html>
