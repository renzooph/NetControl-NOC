@props(['title' => 'Beli Voucher Wi-Fi'])
<!DOCTYPE html>
<html lang="id" class="h-full dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('netcontrol.hotspot.wifi_name', '3Bersaudara WiFi') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-[#090E1A] text-slate-100 antialiased selection:bg-indigo-500/30">
    <div class="min-h-full flex flex-col">
        <header class="border-b border-white/[0.07] bg-[#0D1424]/90 backdrop-blur-lg sticky top-0 z-20">
            <div class="max-w-3xl mx-auto px-4 py-3.5 flex items-center justify-between gap-3">
                <a href="{{ route('portal.buy') }}" class="flex items-center gap-2.5">
                    <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-indigo-500 via-blue-600 to-cyan-500 flex items-center justify-center text-white font-black text-sm shadow-lg shadow-indigo-500/25">
                        WiFi
                    </div>
                    <div>
                        <div class="text-sm font-extrabold tracking-tight text-white">{{ config('netcontrol.hotspot.wifi_name', '3Bersaudara WiFi') }}</div>
                        <div class="text-[11px] text-slate-400">Self-Service Voucher QRIS</div>
                    </div>
                </a>
                <div class="flex items-center gap-2">
                    <a href="{{ route('portal.buy') }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ request()->routeIs('portal.buy') ? 'bg-indigo-600 text-white' : 'bg-white/[0.06] text-slate-300 hover:bg-white/[0.1]' }}">
                        Beli Voucher
                    </a>
                    <a href="{{ route('portal.order-check') }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ request()->routeIs('portal.order-check') ? 'bg-indigo-600 text-white' : 'bg-white/[0.06] text-slate-300 hover:bg-white/[0.1]' }}">
                        Cek Pesanan
                    </a>
                </div>
            </div>
        </header>

        <main class="flex-1 max-w-3xl w-full mx-auto px-4 py-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-white/[0.06] py-5 text-center text-xs text-slate-500">
            <div>Powered by NetControl NOC · Pembayaran QRIS Terverifikasi</div>
        </footer>
    </div>
    @livewireScripts
</body>
</html>
