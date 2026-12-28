@props(['title' => 'TRINET — Internet Rumahan & Hotspot Lokal', 'showMobileNav' => false])
@php
    $brandName = \App\Models\SystemSetting::getValue('brand.name', 'TRINET');
    $supportEmail = \App\Models\SystemSetting::getValue('brand.support_email', 'support@trinet.web.id');
    $supportWa = preg_replace('/\D+/', '', (string) \App\Models\SystemSetting::getValue('brand.support_whatsapp', '6281234567890'));
    $address = \App\Models\SystemSetting::getValue('brand.address', 'Jl. Raya Komunitas Digital No. 12, Indonesia');
    $legalEntity = \App\Models\SystemSetting::getValue('brand.legal_entity', 'TRINET — Layanan Manajemen Jaringan Lokal, Hotspot Wi-Fi & Paket Akses Internet Komunitas/Rumahan');
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0F172A">
    <link rel="manifest" href="/manifest.json">
    <title>{{ $title }} — {{ $brandName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-[#F8FAFC] text-[#0F172A] antialiased selection:bg-sky-500/15 selection:text-sky-700" x-data="{ mobileMenu: false }">
    <div class="min-h-screen flex flex-col">
        {{-- Crisp Minimalist Sticky Navbar --}}
        <header class="sticky top-0 z-40 bg-white/85 backdrop-blur-xl border-b border-slate-200/80">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
                {{-- TRINET Minimal Vector Wordmark Logo --}}
                <a href="{{ route('public.home') }}" class="flex items-center gap-2.5 group">
                    <svg class="w-8 h-8 shrink-0" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <rect width="36" height="36" rx="10" fill="#0F172A"/>
                        <path d="M9 12.5H27" stroke="#38BDF8" stroke-width="2.6" stroke-linecap="round"/>
                        <path d="M18 12.5V25" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round"/>
                        <circle cx="25.5" cy="23.5" r="2.5" fill="#10B981"/>
                    </svg>
                    <div class="flex flex-col">
                        <span class="text-[16px] font-extrabold tracking-tight text-slate-900 leading-none">{{ $brandName }}</span>
                        <span class="text-[10px] font-mono text-slate-500 tracking-wider mt-0.5">trinet.web.id</span>
                    </div>
                </a>

                {{-- Desktop Navigation --}}
                <nav class="hidden md:flex items-center gap-6 text-[13px] font-semibold text-slate-600">
                    <a href="{{ route('public.home') }}" class="hover:text-slate-950 transition {{ request()->routeIs('public.home') ? 'text-slate-950' : '' }}">Beranda</a>
                    <a href="{{ route('public.packages') }}" class="hover:text-slate-950 transition {{ request()->routeIs('public.packages') ? 'text-slate-950' : '' }}">Paket Bulanan</a>
                    <a href="{{ route('portal.voucher') }}" class="hover:text-slate-950 transition {{ request()->routeIs('portal.voucher', 'portal.buy') ? 'text-sky-600' : '' }}">Beli Voucher</a>
                    <a href="{{ route('portal.member') }}" class="hover:text-slate-950 transition {{ request()->routeIs('portal.member') ? 'text-sky-600' : '' }}">Cek Tagihan</a>
                    <a href="{{ route('public.home') }}#faq" class="hover:text-slate-950 transition">Bantuan</a>
                </nav>

                {{-- Right CTAs --}}
                <div class="hidden md:flex items-center gap-2.5">
                    <a href="{{ route('portal.member') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition">
                        Portal Member
                    </a>
                    <a href="{{ route('portal.voucher') }}" class="px-4 py-2 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-semibold shadow-xs transition">
                        Beli Voucher
                    </a>
                </div>

                {{-- Mobile Menu Toggle --}}
                <button type="button" @click="mobileMenu = !mobileMenu" class="md:hidden h-9 w-9 rounded-xl border border-slate-200 bg-white flex items-center justify-center text-slate-700 cursor-pointer" aria-label="Menu">
                    <i data-lucide="menu" class="w-4 h-4"></i>
                </button>
            </div>

            {{-- Mobile Dropdown --}}
            <div x-show="mobileMenu" x-transition class="md:hidden border-t border-slate-200 bg-white px-4 py-4 space-y-2 text-sm font-semibold text-slate-700" style="display:none;">
                <a href="{{ route('public.home') }}" class="block py-2 px-3 rounded-lg hover:bg-slate-50">Beranda</a>
                <a href="{{ route('public.packages') }}" class="block py-2 px-3 rounded-lg hover:bg-slate-50">Paket Bulanan Keluarga</a>
                <a href="{{ route('portal.voucher') }}" class="block py-2 px-3 rounded-lg hover:bg-slate-50">Beli Voucher Wi-Fi</a>
                <a href="{{ route('portal.member') }}" class="block py-2 px-3 rounded-lg hover:bg-slate-50">Portal Member & Cek Tagihan</a>
                <a href="{{ route('portal.order-check') }}" class="block py-2 px-3 rounded-lg hover:bg-slate-50">Cek Pesanan Voucher</a>
                <div class="pt-2 flex gap-2">
                    <a href="{{ route('portal.member') }}" class="flex-1 text-center py-2.5 rounded-xl border border-slate-200 text-xs font-semibold">Portal Member</a>
                    <a href="{{ route('portal.voucher') }}" class="flex-1 text-center py-2.5 rounded-xl bg-[#0F172A] text-white text-xs font-semibold">Beli Voucher</a>
                </div>
            </div>
        </header>

        {{-- Main Content --}}
        <main class="flex-1 {{ $showMobileNav ? 'pb-20 sm:pb-8' : '' }}">
            {{ $slot }}
        </main>

        {{-- Professional KYC-Ready Footer --}}
        <footer class="bg-white border-t border-slate-200 mt-16">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12 grid grid-cols-1 md:grid-cols-12 gap-8 text-xs text-slate-600">
                <div class="md:col-span-5 space-y-3">
                    <div class="flex items-center gap-2">
                        <span class="h-7 w-7 rounded-lg bg-[#0F172A] text-white font-extrabold flex items-center justify-center text-xs">T</span>
                        <span class="text-sm font-extrabold text-slate-900">{{ $brandName }}</span>
                    </div>
                    <p class="leading-relaxed text-slate-500">{{ $legalEntity }}. Dikelola dengan manajemen bandwidth pintar CAKE Anti-Lag QoS untuk pengalaman belajar, bekerja, dan hiburan rumahan yang stabil.</p>
                    <div class="space-y-1 text-slate-500 pt-1">
                        <div><strong class="text-slate-700">Alamat Layanan:</strong> {{ $address }}</div>
                        <div><strong class="text-slate-700">Email Resmi:</strong> <a href="mailto:{{ $supportEmail }}" class="text-sky-600 hover:underline">{{ $supportEmail }}</a></div>
                        <div><strong class="text-slate-700">WhatsApp Layanan:</strong> <a href="https://wa.me/{{ $supportWa }}" target="_blank" class="text-sky-600 hover:underline">+{{ $supportWa }}</a></div>
                    </div>
                </div>

                <div class="md:col-span-2 space-y-2.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-900">Layanan</div>
                    <ul class="space-y-2">
                        <li><a href="{{ route('public.packages') }}" class="hover:text-slate-900">Paket Keluarga</a></li>
                        <li><a href="{{ route('portal.voucher') }}" class="hover:text-slate-900">Voucher Hotspot</a></li>
                        <li><a href="{{ route('portal.member') }}" class="hover:text-slate-900">Portal Member</a></li>
                        <li><a href="{{ route('portal.order-check') }}" class="hover:text-slate-900">Cek Pesanan</a></li>
                        <li><a href="{{ route('public.about') }}" class="hover:text-slate-900">Tentang TRINET</a></li>
                    </ul>
                </div>

                <div class="md:col-span-2 space-y-2.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-900">Kebijakan & Legal</div>
                    <ul class="space-y-2">
                        <li><a href="{{ route('public.terms') }}" class="hover:text-slate-900">Syarat & Ketentuan</a></li>
                        <li><a href="{{ route('public.privacy') }}" class="hover:text-slate-900">Kebijakan Privasi</a></li>
                        <li><a href="{{ route('public.refund') }}" class="hover:text-slate-900">Kebijakan Pengembalian</a></li>
                        <li><a href="{{ route('login') }}" class="text-slate-400 hover:text-slate-700">NOC Controller Login</a></li>
                    </ul>
                </div>

                <div class="md:col-span-3 space-y-2.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-900">Metode Pembayaran</div>
                    <p class="text-slate-500">Mendukung pembayaran non-tunai instan terverifikasi & transfer lokal.</p>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        <span class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 font-mono text-[11px] font-bold text-slate-800">QRIS</span>
                        <span class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 font-mono text-[11px] font-bold text-slate-800">Virtual Account</span>
                        <span class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 font-mono text-[11px] font-bold text-slate-800">Transfer Bank</span>
                        <span class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 font-mono text-[11px] font-bold text-slate-800">Tunai / Agen</span>
                    </div>
                </div>
            </div>
            <div class="border-t border-slate-100 py-4 text-center text-[11px] text-slate-400">
                &copy; {{ date('Y') }} {{ $brandName }} (trinet.web.id). Seluruh hak cipta dilindungi.
            </div>
        </footer>

        @if ($showMobileNav)
            {{-- PWA Mobile Bottom Navigation --}}
            <nav class="sm:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur-lg border-t border-slate-200 px-3 py-2 grid grid-cols-4 gap-1 text-[10px] font-semibold">
                <a href="{{ route('public.home') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-lg {{ request()->routeIs('public.home') ? 'text-sky-600' : 'text-slate-500' }}">
                    <i data-lucide="home" class="w-4 h-4"></i><span>Beranda</span>
                </a>
                <a href="{{ route('portal.member') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-lg {{ request()->routeIs('portal.member') ? 'text-sky-600' : 'text-slate-500' }}">
                    <i data-lucide="user-check" class="w-4 h-4"></i><span>Member</span>
                </a>
                <a href="{{ route('portal.voucher') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-lg {{ request()->routeIs('portal.voucher', 'portal.buy') ? 'text-sky-600' : 'text-slate-500' }}">
                    <i data-lucide="ticket" class="w-4 h-4"></i><span>Voucher</span>
                </a>
                <a href="{{ route('portal.order-check') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-lg {{ request()->routeIs('portal.order-check') ? 'text-sky-600' : 'text-slate-500' }}">
                    <i data-lucide="search" class="w-4 h-4"></i><span>Pesanan</span>
                </a>
            </nav>
        @endif
    </div>
    @livewireScripts
</body>
</html>
