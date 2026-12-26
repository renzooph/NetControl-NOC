<div class="space-y-6">
    <div>
        <h1 class="text-xl font-extrabold text-white">Cek Pesanan Voucher</h1>
        <p class="text-xs text-slate-400 mt-1">Masukkan <strong>Order ID</strong> dan <strong>PIN 6-digit</strong> atau <strong>Nomor WhatsApp</strong> yang dipakai saat checkout.</p>
    </div>

    <form wire:submit="lookup" class="rounded-2xl border border-white/[0.08] bg-[#111827] p-5 space-y-4">
        @if ($errorMessage)
            <div class="rounded-xl bg-rose-500/10 border border-rose-500/30 px-3.5 py-2.5 text-xs text-rose-200">{{ $errorMessage }}</div>
        @endif

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">Order ID</label>
                <input type="text" wire:model="orderCode" placeholder="ORD-20261226..."
                       class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3.5 py-2.5 text-sm font-mono text-white outline-none focus:border-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">PIN Verifikasi / No. WhatsApp</label>
                <input type="text" wire:model="verificationSecret" placeholder="6 digit PIN atau 08xxx"
                       class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3.5 py-2.5 text-sm font-mono text-white outline-none focus:border-indigo-500">
            </div>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold cursor-pointer">
            Cari Pesanan
        </button>
    </form>

    @if ($order)
        <div class="rounded-2xl border border-white/[0.08] bg-[#111827] p-5 space-y-4">
            <div class="flex flex-wrap justify-between gap-2 border-b border-white/[0.07] pb-3">
                <div>
                    <div class="font-mono text-sm font-bold text-white">{{ $order->order_code }}</div>
                    <div class="text-xs text-slate-400">{{ $order->profile?->name }} · {{ $order->quantity }}x</div>
                </div>
                <div class="text-right">
                    <div class="font-mono font-bold text-sky-400">{{ \App\Support\Formatters::rupiah($order->amount_idr) }}</div>
                    <span class="text-[11px] uppercase font-bold {{ $order->payment_status === 'paid' ? 'text-emerald-400' : 'text-amber-400' }}">
                        {{ $order->payment_status }} / {{ $order->fulfillment_status }}
                    </span>
                </div>
            </div>

            @if ($order->payment_status === 'paid' && $order->fulfillment_status === 'fulfilled')
                <div class="space-y-2.5">
                    @foreach ($order->items as $item)
                        @if ($item->voucher)
                            @php $pass = $item->voucher->getPlainPassword(); @endphp
                            <div class="rounded-xl bg-[#0B101B] border border-emerald-500/30 p-4 flex items-center justify-between gap-3">
                                <div>
                                    <div class="text-[11px] text-slate-400">Kode Voucher</div>
                                    <div class="font-mono text-xl font-extrabold text-white">{{ $item->voucher->username }}</div>
                                    @if ($pass !== $item->voucher->username)
                                        <div class="text-xs text-slate-400">Password: <strong class="font-mono text-sky-300">{{ $pass }}</strong></div>
                                    @endif
                                </div>
                                <button type="button" onclick="navigator.clipboard.writeText('{{ $item->voucher->username }}')"
                                        class="px-3 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold cursor-pointer">
                                    Salin
                                </button>
                            </div>
                        @endif
                    @endforeach
                </div>
            @elseif ($order->payment_status === 'paid')
                <p class="text-xs text-amber-300">Pembayaran lunas, voucher sedang dalam antrean aktivasi router. Coba cek kembali dalam 1 menit.</p>
            @else
                <p class="text-xs text-slate-400">Status pembayaran saat ini: <strong>{{ strtoupper($order->payment_status) }}</strong>.</p>
            @endif
        </div>
    @endif
</div>
