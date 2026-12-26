<div class="space-y-6">
    @if ($isSimulatedMode)
        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-200 flex items-center justify-between gap-2">
            <span><strong>Mode Sandbox / Simulasi Aktif:</strong> Transaksi QRIS di sini menggunakan simulator dan tidak tercatat sebagai pendapatan produksi.</span>
        </div>
    @endif

    @if (! $defaultGateway)
        <div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-5 text-sm text-rose-200">
            <div class="font-bold">Payment Gateway QRIS Belum Dikonfigurasi</div>
            <p class="text-xs text-rose-200/80 mt-1">Pembelian mandiri QRIS sementara belum aktif. Hubungi admin Wi-Fi atau kasir terdekat.</p>
        </div>
    @endif

    @if ($errorMessage)
        <div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs font-medium text-rose-200">
            {{ $errorMessage }}
        </div>
    @endif

    @if ($activeOrder)
        {{-- Active QRIS Checkout / Voucher Delivery View --}}
        <div class="rounded-3xl border border-white/[0.08] bg-[#111827] p-5 sm:p-7 shadow-2xl space-y-5"
             @if ($activeOrder->payment_status === 'pending' || ($activeOrder->payment_status === 'paid' && $activeOrder->fulfillment_status !== 'fulfilled'))
                 wire:poll.5s="checkPaymentStatus"
             @endif>
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-white/[0.07] pb-4">
                <div>
                    <div class="text-xs text-slate-400">Order ID</div>
                    <div class="font-mono text-base font-bold text-white">{{ $activeOrder->order_code }}</div>
                    @if ($lookupPin)
                        <div class="mt-1 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-500/15 border border-indigo-500/30 text-[11px] text-indigo-200">
                            <span>PIN Cek Pesanan:</span>
                            <strong class="font-mono tracking-wider">{{ $lookupPin }}</strong>
                        </div>
                    @endif
                </div>
                <div class="text-right">
                    <div class="text-xs text-slate-400">Total Bayar</div>
                    <div class="font-mono text-xl font-extrabold text-sky-400">{{ \App\Support\Formatters::rupiah($activeOrder->amount_idr) }}</div>
                    <span class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase
                        {{ $activeOrder->payment_status === 'paid' ? 'bg-emerald-500/20 text-emerald-300' : ($activeOrder->payment_status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300') }}">
                        {{ $activeOrder->payment_status }}
                    </span>
                </div>
            </div>

            @if ($statusNotice)
                <div class="rounded-xl bg-sky-500/10 border border-sky-500/25 px-3.5 py-2.5 text-xs text-sky-200">
                    {{ $statusNotice }}
                </div>
            @endif

            @if ($activeOrder->payment_status === 'paid' && $activeOrder->fulfillment_status === 'fulfilled')
                {{-- Fulfilled Vouchers --}}
                <div class="rounded-2xl bg-emerald-500/10 border border-emerald-500/30 p-4 space-y-3">
                    <div class="text-sm font-bold text-emerald-300">Pembayaran Berhasil! Voucher Anda Siap Digunakan</div>
                    <div class="grid gap-3">
                        @foreach ($activeOrder->items as $item)
                            @if ($item->voucher)
                                @php $pass = $item->voucher->getPlainPassword(); @endphp
                                <div class="rounded-2xl bg-[#0B101B] border border-white/[0.08] p-4 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div class="text-[11px] uppercase tracking-wider text-slate-400">{{ $activeOrder->profile?->name }}</div>
                                        <div class="font-mono text-2xl font-extrabold text-white tracking-wider mt-0.5">{{ $item->voucher->username }}</div>
                                        @if ($pass !== $item->voucher->username)
                                            <div class="text-xs text-slate-400 mt-1">Password: <span class="font-mono font-bold text-sky-300">{{ $pass }}</span></div>
                                        @endif
                                    </div>
                                    <button type="button"
                                            onclick="navigator.clipboard.writeText('{{ $item->voucher->username }}')"
                                            class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
                                        Salin Kode
                                    </button>
                                </div>
                            @endif
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-400">Simpan Order ID dan PIN Anda jika ingin membuka kembali voucher di halaman <a href="{{ route('portal.order-check') }}" class="text-indigo-400 underline">Cek Pesanan</a>.</p>
                </div>
            @elseif ($activeOrder->payment_status === 'paid')
                <div class="rounded-2xl bg-amber-500/10 border border-amber-500/30 p-4 text-xs text-amber-200 space-y-2">
                    <div class="font-bold text-sm">Pembayaran Diterima — Mengaktifkan Akun Hotspot</div>
                    <p>Sistem sedang membuat akun voucher Anda di router MikroTik. Jangan melakukan pembayaran ulang; halaman ini akan otomatis memperbarui status.</p>
                </div>
            @elseif ($activeOrder->payment_status === 'pending')
                {{-- Pending QRIS Payment --}}
                <div class="text-center space-y-4">
                    <div class="text-xs text-slate-400">
                        Scan QRIS di bawah menggunakan Dana, OVO, GoPay, ShopeePay, BCA, BRI, Mandiri, atau Mobile Banking lain.
                    </div>
                    <div class="inline-block bg-white p-4 rounded-2xl shadow-lg">
                        @if ($activeOrder->qris_image_url)
                            <img src="{{ $activeOrder->qris_image_url }}" alt="QRIS Payment Code" class="w-56 h-56 mx-auto">
                        @else
                            <div class="w-56 h-56 flex flex-col items-center justify-center border-2 border-dashed border-slate-300 rounded-xl p-3 text-slate-800">
                                <div class="text-xs font-extrabold uppercase tracking-wider text-indigo-700">QRIS {{ strtoupper($activeOrder->gateway?->provider ?? 'PAY') }}</div>
                                <div class="text-[10px] font-mono text-slate-500 break-all mt-2 line-clamp-5">{{ $activeOrder->qris_payload }}</div>
                                <div class="mt-3 text-sm font-black">{{ \App\Support\Formatters::rupiah($activeOrder->amount_idr) }}</div>
                            </div>
                        @endif
                    </div>

                    <div class="text-xs text-slate-400">
                        Berlaku hingga: <strong class="font-mono text-amber-300">{{ \App\Support\Formatters::jakartaTime($activeOrder->expires_at, 'H:i:s') }} WIB</strong>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-2.5 pt-2">
                        <button type="button" wire:click="checkPaymentStatus" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
                            Cek Status Pembayaran
                        </button>
                        @if ($activeOrder->qris_image_url)
                            <a href="{{ $activeOrder->qris_image_url }}" download="qris-{{ $activeOrder->order_code }}.png" class="px-4 py-2.5 rounded-xl bg-white/[0.08] hover:bg-white/[0.14] text-slate-200 text-xs font-semibold">
                                Download QR
                            </a>
                        @endif
                        @if ($activeOrder->is_simulated && $activeOrder->gateway?->provider === 'sandbox')
                            <button type="button" wire:click="simulateSandboxPayment" class="px-4 py-2.5 rounded-xl bg-amber-500/20 border border-amber-500/40 hover:bg-amber-500/30 text-amber-200 text-xs font-bold cursor-pointer">
                                [Sandbox] Simulasikan Pembayaran Lunas
                            </button>
                        @endif
                    </div>
                </div>
            @endif

            <div class="pt-3 border-t border-white/[0.06] flex justify-between items-center">
                <button type="button" wire:click="resetOrder" class="text-xs text-slate-400 hover:text-white cursor-pointer">
                    ← Beli Paket Lain
                </button>
                <span class="text-[11px] text-slate-500">Gateway: {{ $activeOrder->gateway?->display_name }}</span>
            </div>
        </div>
    @else
        {{-- Package Selection Grid --}}
        <div class="space-y-2">
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white">Pilih Paket Voucher Wi-Fi</h1>
            <p class="text-xs sm:text-sm text-slate-400">Bayar instan menggunakan QRIS — kode voucher langsung aktif setelah pembayaran terverifikasi.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            @forelse ($profiles as $pkg)
                @php $selected = $selectedProfileId === $pkg->id; @endphp
                <button type="button" wire:click="selectProfile({{ $pkg->id }})"
                        class="text-left rounded-2xl p-4 border transition cursor-pointer {{ $selected ? 'bg-indigo-600/15 border-indigo-500 ring-2 ring-indigo-500/30' : 'bg-[#111827] border-white/[0.07] hover:border-white/20' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="inline-block w-2.5 h-2.5 rounded-full mr-1.5" style="background: {{ $pkg->color_hex }}"></span>
                            <span class="text-sm font-bold text-white">{{ $pkg->name }}</span>
                        </div>
                        <span class="font-mono text-base font-extrabold text-sky-400">{{ \App\Support\Formatters::rupiah($pkg->price_idr) }}</span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2 text-[11px] text-slate-300">
                        <span class="px-2 py-0.5 rounded-lg bg-white/[0.06] font-mono">{{ $pkg->speedLabel() }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-white/[0.06]">{{ \App\Support\Formatters::duration($pkg->validity_seconds ?? $pkg->uptime_limit_seconds) }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-white/[0.06]">{{ $pkg->quota_limit_bytes ? round($pkg->quota_limit_bytes / 1073741824, 1).' GB' : 'Unlimited Kuota' }}</span>
                    </div>
                    @if ($pkg->description)
                        <p class="mt-2 text-xs text-slate-400">{{ $pkg->description }}</p>
                    @endif
                </button>
            @empty
                <div class="col-span-full rounded-2xl border border-white/[0.07] bg-[#111827] p-8 text-center text-sm text-slate-400">
                    Belum ada paket voucher publik yang aktif.
                </div>
            @endforelse
        </div>

        @if ($selectedProfileId)
            <form wire:submit="createOrder" class="rounded-2xl border border-indigo-500/30 bg-[#111827] p-5 space-y-4">
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Nomor WhatsApp (Opsional)</label>
                        <input type="text" wire:model="customerWhatsapp" placeholder="08xxxxxxxxxx"
                               class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3.5 py-2.5 text-sm text-white focus:border-indigo-500 outline-none">
                        <p class="text-[11px] text-slate-500 mt-1">Digunakan untuk pengiriman & verifikasi ulang pesanan.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Jumlah Voucher</label>
                        <input type="number" wire:model="quantity" min="1" max="10"
                               class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3.5 py-2.5 text-sm font-mono text-white focus:border-indigo-500 outline-none">
                    </div>
                </div>
                <button type="submit" wire:loading.attr="disabled"
                        class="w-full py-3 rounded-xl bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 text-white font-bold text-sm shadow-lg shadow-indigo-600/25 transition cursor-pointer">
                    <span wire:loading.remove>Buat Invoice QRIS Sekarang</span>
                    <span wire:loading>Membuat Invoice QRIS...</span>
                </button>
            </form>
        @endif
    @endif
</div>
