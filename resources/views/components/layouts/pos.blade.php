@props(['title' => 'Cashier POS'])
<!DOCTYPE html>
<html lang="id" class="h-full dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — NetControl POS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-[#0B101B] text-slate-100 antialiased"
      x-data="{ toast: null, showToast(msg, type = 'success') { this.toast = {msg, type}; clearTimeout(this._t); this._t = setTimeout(() => this.toast = null, 4000); } }"
      x-on:noc-toast.window="showToast($event.detail.message || $event.detail[0]?.message || 'Done', $event.detail.type || $event.detail[0]?.type || 'success')">
    <header class="sticky top-0 z-30 bg-[#0F1624]/95 backdrop-blur-xl border-b border-white/[0.07] px-4 py-3 flex items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-indigo-600 to-sky-500 text-white flex items-center justify-center font-extrabold text-sm shadow-md">
                POS
            </div>
            <div>
                <div class="text-sm font-extrabold tracking-tight text-white leading-tight">NetControl Cashier POS</div>
                <div class="text-[11px] text-slate-400">{{ auth()->user()?->name }} · {{ auth()->user()?->primaryRoleName() }}</div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            @if (auth()->user()?->hasPermission('hotspot.view'))
                <a href="{{ route('hotspot.dashboard') }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white/[0.06] hover:bg-white/[0.12] text-slate-200 transition">
                    Dashboard
                </a>
            @endif
            @if (auth()->user()?->hasPermission('voucher.view'))
                <a href="{{ route('hotspot.sales') }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white/[0.06] hover:bg-white/[0.12] text-slate-200 transition">
                    Riwayat
                </a>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 transition cursor-pointer">
                    Keluar
                </button>
            </form>
        </div>
    </header>

    <main class="max-w-6xl mx-auto p-4 sm:p-6">
        {{ $slot }}
    </main>

    <div x-show="toast" x-transition class="fixed bottom-4 right-4 z-50 px-4 py-3 rounded-2xl text-xs font-semibold shadow-xl border"
         :class="toast?.type === 'error' ? 'bg-rose-950 border-rose-500/40 text-rose-100' : 'bg-emerald-950 border-emerald-500/40 text-emerald-100'"
         style="display: none;" x-text="toast?.msg"></div>
    @livewireScripts
</body>
</html>
