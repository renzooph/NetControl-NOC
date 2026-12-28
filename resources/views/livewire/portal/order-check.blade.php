<div class="max-w-2xl mx-auto px-4 sm:px-6 py-12 space-y-6">
    <div>
        <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">TRINET Order Lookup</div>
        <h1 class="text-2xl font-extrabold text-slate-900 mt-1">Cek Pesanan Voucher</h1>
        <p class="text-xs sm:text-sm text-slate-600 mt-1">Masukkan <strong>Order ID</strong> beserta <strong>PIN 6-digit</strong> atau <strong>Nomor WhatsApp</strong> yang digunakan saat pembelian.</p>
    </div>

    <form wire:submit="lookup" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
        @if ($errorMessage)
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs text-rose-700 font-medium">{{ $errorMessage }}</div>
        @endif

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Order ID</label>
                <input type="text" wire:model="orderCode" placeholder="ORD-20261229..."
                       class="w-full rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-sm font-mono text-slate-900 outline-none focus:border-sky-500 focus:bg-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">PIN Verifikasi / No. WhatsApp</label>
                <input type="text" wire:model="verificationSecret" placeholder="6 digit PIN atau 08xxx"
                       class="w-full rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-sm font-mono text-slate-900 outline-none focus:border-sky-500 focus:bg-white">
            </div>
        </div>
        <button type="submit" class="w-full py-3 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
            Cari Pesanan &rarr;
        </button>
    </form>

    @if ($order)
        <div class="rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-xs">
            <div class="flex flex-wrap justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <div class="font-mono text-sm font-bold text-slate-900">{{ $order->order_code }}</div>
                    <div class="text-xs text-slate-500">{{ $order->profile?->name }} · {{ $order->quantity }}x · {{ $order->profile?->speedLabel() }}</div>
                </div>
                <div class="text-right">
                    <div class="font-mono font-bold text-sky-600">{{ \App\Support\Formatters::rupiah($order->amount_idr) }}</div>
                    <span class="text-[11px] uppercase font-bold {{ $order->payment_status === 'paid' ? 'text-emerald-600' : 'text-amber-600' }}">
                        {{ $order->payment_status }} / {{ $order->fulfillment_status }}
                    </span>
                </div>
            </div>

            @if ($order->payment_status === 'paid' && $order->fulfillment_status === 'fulfilled')
                <div class="space-y-2.5">
                    @foreach ($order->items as $item)
                        @if ($item->voucher)
                            @php $pass = $item->voucher->getPlainPassword(); @endphp
                            <div class="rounded-xl bg-emerald-50/60 border border-emerald-200 p-4 flex items-center justify-between gap-3">
                                <div>
                                    <div class="text-[11px] text-slate-500 font-semibold">Kode Voucher TRINET</div>
                                    <div class="font-mono text-xl font-extrabold text-slate-900">{{ $item->voucher->username }}</div>
                                    @if ($pass !== $item->voucher->username)
                                        <div class="text-xs text-slate-500">Password: <strong class="font-mono text-sky-700">{{ $pass }}</strong></div>
                                    @endif
                                </div>
                                <button type="button" onclick="navigator.clipboard.writeText('{{ $item->voucher->username }}')"
                                        class="px-3.5 py-2 rounded-xl bg-[#0F172A] text-white text-xs font-bold cursor-pointer">
                                    Salin
                                </button>
                            </div>
                        @endif
                    @endforeach
                </div>
            @elseif ($order->payment_status === 'paid')
                <p class="text-xs text-amber-700">Pembayaran lunas, voucher sedang dalam proses aktivasi di router TRINET. Silakan cek kembali 1 menit lagi.</p>
            @else
                <p class="text-xs text-slate-500">Status pembayaran saat ini: <strong class="text-slate-800">{{ strtoupper($order->payment_status) }}</strong>.</p>
            @endif
        </div>
    @endif
</div>
