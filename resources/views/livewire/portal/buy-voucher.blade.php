<div class="max-w-6xl mx-auto px-4 sm:px-6 py-10 space-y-6">
    {{-- Header + Subtle Payment Status Pill (No Ugly Giant Red Banners) --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">TRINET Voucher Store</div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 mt-1">Beli Voucher Wi-Fi Instan</h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-1">Pilih durasi dan kecepatan Mbps sesuai kebutuhan Anda. Kode aktif otomatis setelah pembayaran lunas.</p>
        </div>
        <a href="{{ route('portal.order-check') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700">
            Cek Pesanan Sebelumnya &rarr;
        </a>
    </div>

    @if (! $defaultGateway || $isSimulatedMode)
        <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-3 text-xs text-slate-700 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="h-2 w-2 rounded-full bg-sky-500 shrink-0"></span>
                @if (! $defaultGateway)
                    <span>Pembayaran otomatis sedang aktivasi — order juga dapat dibantu langsung via <strong>Admin WhatsApp</strong>.</span>
                @else
                    <span>Mode uji coba QRIS Sandbox aktif — pembayaran otomatis produksi sedang dalam aktivasi, order juga dapat dibantu via <strong>Admin WhatsApp</strong>.</span>
                @endif
            </div>
            <a href="https://wa.me/{{ $supportWa }}?text={{ urlencode('Halo Admin TRINET, saya ingin membeli voucher Wi-Fi.') }}" target="_blank"
               class="px-3 py-1.5 rounded-lg bg-white border border-sky-200 hover:border-sky-300 text-sky-700 font-semibold whitespace-nowrap">
                Chat Admin WhatsApp &rarr;
            </a>
        </div>
    @endif

    @if ($errorMessage)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700">
            {{ $errorMessage }}
        </div>
    @endif

    @if ($activeOrder)
        {{-- Active QRIS Checkout & Voucher Delivery Card --}}
        <div class="max-w-xl mx-auto rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 shadow-sm space-y-6"
             @if ($activeOrder->payment_status === 'pending' || ($activeOrder->payment_status === 'paid' && $activeOrder->fulfillment_status !== 'fulfilled'))
                 wire:poll.5s="checkPaymentStatus"
             @endif>
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <div class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Order ID</div>
                    <div class="font-mono text-base font-bold text-slate-900">{{ $activeOrder->order_code }}</div>
                    @if ($lookupPin)
                        <div class="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-[11px] text-slate-700">
                            <span>PIN Cek Pesanan:</span>
                            <strong class="font-mono text-slate-950 tracking-wider">{{ $lookupPin }}</strong>
                        </div>
                    @endif
                </div>
                <div class="text-right">
                    <div class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Total Bayar</div>
                    <div class="font-mono text-xl font-extrabold text-sky-600">{{ \App\Support\Formatters::rupiah($activeOrder->amount_idr) }}</div>
                    <span class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase
                        {{ $activeOrder->payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($activeOrder->payment_status === 'pending' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-rose-50 text-rose-700 border border-rose-200') }}">
                        {{ $activeOrder->payment_status }}
                    </span>
                </div>
            </div>

            @if ($statusNotice)
                <div class="rounded-xl bg-sky-50 border border-sky-200 px-3.5 py-2.5 text-xs text-sky-800">
                    {{ $statusNotice }}
                </div>
            @endif

            @if ($activeOrder->payment_status === 'paid' && $activeOrder->fulfillment_status === 'fulfilled')
                <div class="rounded-2xl bg-emerald-50/70 border border-emerald-200 p-5 space-y-4">
                    <div class="text-sm font-bold text-emerald-800">Pembayaran Lunas! Kode Voucher TRINET Anda Siap Digunakan</div>
                    <div class="grid gap-3">
                        @foreach ($activeOrder->items as $item)
                            @if ($item->voucher)
                                @php $pass = $item->voucher->getPlainPassword(); @endphp
                                <div class="rounded-xl bg-white border border-emerald-200 p-4 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div class="text-[11px] font-semibold text-slate-500">{{ $activeOrder->profile?->name }} · {{ $activeOrder->profile?->speedLabel() }}</div>
                                        <div class="font-mono text-2xl font-extrabold text-slate-900 tracking-wider mt-0.5">{{ $item->voucher->username }}</div>
                                        @if ($pass !== $item->voucher->username)
                                            <div class="text-xs text-slate-500 mt-1">Password: <span class="font-mono font-bold text-sky-700">{{ $pass }}</span></div>
                                        @endif
                                    </div>
                                    <button type="button"
                                            onclick="navigator.clipboard.writeText('{{ $item->voucher->username }}')"
                                            class="px-4 py-2 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
                                        Salin Kode
                                    </button>
                                </div>
                            @endif
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-600">Simpan Order ID dan PIN di atas untuk membuka ulang voucher kapan saja di <a href="{{ route('portal.order-check') }}" class="text-sky-600 font-semibold underline">Cek Pesanan</a>.</p>
                </div>
            @elseif ($activeOrder->payment_status === 'paid')
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 text-xs text-amber-800 space-y-1">
                    <div class="font-bold">Pembayaran Diterima — Mengaktifkan Voucher di Router TRINET</div>
                    <p>Jangan membayar ulang. Halaman ini akan otomatis memperbarui status begitu akun selesai diaktifkan.</p>
                </div>
            @elseif ($activeOrder->payment_status === 'pending')
                <div class="text-center space-y-4">
                    <p class="text-xs text-slate-600">Scan QRIS menggunakan BCA, BRI, Mandiri, BNI, Dana, OVO, GoPay, atau ShopeePay.</p>
                    <div class="inline-block bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
                        @if ($activeOrder->qris_image_url && ! str_contains($activeOrder->qris_image_url, 'http'))
                            <img src="{{ $activeOrder->qris_image_url }}" alt="QRIS Payment" class="w-52 h-52 mx-auto">
                        @else
                            <div class="w-52 h-52 flex flex-col items-center justify-center border border-dashed border-slate-300 rounded-xl p-3 bg-slate-50">
                                <div class="text-xs font-extrabold uppercase tracking-wider text-slate-900">QRIS {{ strtoupper($activeOrder->gateway?->provider ?? 'TRINET') }}</div>
                                <div class="text-[10px] font-mono text-slate-500 break-all mt-2 line-clamp-5">{{ $activeOrder->qris_payload }}</div>
                                <div class="mt-3 font-mono text-sm font-black text-sky-700">{{ \App\Support\Formatters::rupiah($activeOrder->amount_idr) }}</div>
                            </div>
                        @endif
                    </div>

                    <div class="text-xs text-slate-500">
                        Batas bayar: <strong class="font-mono text-slate-900">{{ \App\Support\Formatters::jakartaTime($activeOrder->expires_at, 'H:i:s') }}</strong>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-2.5 pt-2">
                        <button type="button" wire:click="checkPaymentStatus" class="px-5 py-2.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
                            Cek Status Pembayaran
                        </button>
                        @if ($activeOrder->is_simulated && $activeOrder->gateway?->provider === 'sandbox')
                            <button type="button" wire:click="simulateSandboxPayment" class="px-4 py-2.5 rounded-xl bg-amber-50 border border-amber-300 hover:bg-amber-100 text-amber-800 text-xs font-bold cursor-pointer">
                                [Sandbox] Simulasikan Lunas
                            </button>
                        @endif
                    </div>
                </div>
            @endif

            <div class="pt-4 border-t border-slate-100 flex justify-between items-center text-xs">
                <button type="button" wire:click="resetOrder" class="text-slate-500 hover:text-slate-900 font-semibold cursor-pointer">&larr; Pilih Paket Lain</button>
                <span class="font-mono text-[11px] text-slate-400">{{ $activeOrder->gateway?->display_name }}</span>
            </div>
        </div>
    @else
        {{-- Category Filter Pills --}}
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['all' => 'Semua Paket', 'daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'] as $catKey => $catLabel)
                <button type="button" wire:click="$set('category', '{{ $catKey }}')"
                        class="px-4 py-2 rounded-full text-xs font-semibold transition cursor-pointer {{ $category === $catKey ? 'bg-[#0F172A] text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:border-slate-300 hover:text-slate-900' }}">
                    {{ $catLabel }}
                </button>
            @endforeach
        </div>

        <div class="grid lg:grid-cols-12 gap-6 items-start">
            {{-- Package Cards Grid --}}
            <div class="lg:col-span-8 grid sm:grid-cols-2 gap-4">
                @forelse ($profiles as $pkg)
                    @php $selected = $selectedProfileId === $pkg->id; @endphp
                    <button type="button" wire:click="selectProfile({{ $pkg->id }})"
                            class="text-left rounded-2xl p-5 transition cursor-pointer flex flex-col justify-between gap-4 {{ $selected ? 'bg-white border-2 border-sky-600 ring-4 ring-sky-500/10 shadow-sm' : 'bg-white border border-slate-200 hover:border-slate-300' }}">
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="font-bold text-base text-slate-900">{{ $pkg->name }}</div>
                                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-mono text-[11px] font-semibold">
                                    {{ \App\Support\Formatters::duration($pkg->validity_seconds ?? $pkg->uptime_limit_seconds) }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 font-mono font-bold">{{ $pkg->speedLabel() }}</span>
                                <span class="text-slate-500">{{ $pkg->quota_limit_bytes ? round($pkg->quota_limit_bytes / 1073741824, 1).' GB' : 'Unlimited Kuota' }}</span>
                            </div>
                        </div>
                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between">
                            <span class="font-mono text-xl font-extrabold text-slate-900">{{ \App\Support\Formatters::rupiah($pkg->price_idr) }}</span>
                            <span class="text-xs font-semibold {{ $selected ? 'text-sky-600' : 'text-slate-400' }}">
                                {{ $selected ? '✓ Dipilih' : 'Pilih Paket' }}
                            </span>
                        </div>
                    </button>
                @empty
                    <div class="col-span-full rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
                        Tidak ada paket voucher pada kategori ini.
                    </div>
                @endforelse
            </div>

            {{-- Clean Side Checkout Sheet --}}
            <div class="lg:col-span-4 rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs sticky top-24 space-y-4">
                <div class="text-sm font-extrabold text-slate-900">Ringkasan Pembelian</div>

                @if ($selectedProfile)
                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-4 space-y-1.5">
                        <div class="flex justify-between text-xs">
                            <span class="font-bold text-slate-900">{{ $selectedProfile->name }}</span>
                            <span class="font-mono text-sky-700 font-semibold">{{ $selectedProfile->speedLabel() }}</span>
                        </div>
                        <div class="flex justify-between text-xs text-slate-500">
                            <span>Harga × {{ $quantity }}</span>
                            <span class="font-mono font-extrabold text-base text-slate-900">{{ \App\Support\Formatters::rupiah($selectedProfile->price_idr * $quantity) }}</span>
                        </div>
                    </div>

                    <form wire:submit="createOrder" class="space-y-3.5">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor WhatsApp (Opsional)</label>
                            <input type="text" wire:model="customerWhatsapp" placeholder="08xxxxxxxxxx"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 focus:border-sky-500 focus:bg-white outline-none">
                            <p class="text-[11px] text-slate-500 mt-1">Untuk cek ulang pesanan jika browser tertutup.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Jumlah Voucher</label>
                            <input type="number" wire:model.live="quantity" min="1" max="10"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-mono text-slate-900 focus:border-sky-500 focus:bg-white outline-none">
                        </div>

                        @if ($defaultGateway)
                            <button type="submit" wire:loading.attr="disabled"
                                    class="w-full py-3 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                                <span wire:loading.remove>Bayar via QRIS Sekarang &rarr;</span>
                                <span wire:loading>Membuat Invoice QRIS...</span>
                            </button>
                        @endif

                        <a href="https://wa.me/{{ $supportWa }}?text={{ urlencode('Halo Admin TRINET, saya mau pesan '.$quantity.'x Voucher '.$selectedProfile->name.' ('.\App\Support\Formatters::rupiah($selectedProfile->price_idr * $quantity).').') }}"
                           target="_blank"
                           class="block w-full text-center py-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition">
                            Order Dibantu Admin WhatsApp
                        </a>
                    </form>
                @else
                    <div class="rounded-xl bg-slate-50 border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500">
                        Ketuk salah satu paket voucher di samping untuk melanjutkan pembayaran.
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
