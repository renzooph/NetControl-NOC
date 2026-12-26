<div class="grid lg:grid-cols-12 gap-5">
    {{-- Left: Big Touch-Friendly Package Cards --}}
    <div class="lg:col-span-7 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-lg font-extrabold text-white">Pilih Paket Voucher</h1>
                <p class="text-xs text-slate-400">Tap kartu paket untuk transaksi cepat kasir.</p>
            </div>
            @if (! $openSession)
                <button type="button" wire:click="openSession" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                    Buka Shift Kasir
                </button>
            @else
                <span class="px-3 py-1.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-xs font-mono">
                    Shift Aktif · Kas: {{ \App\Support\Formatters::rupiah($openSession->expected_cash_idr) }}
                </span>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach ($profiles as $pkg)
                @php $active = $selectedProfileId === $pkg->id; @endphp
                <button type="button" wire:click="selectProfile({{ $pkg->id }})"
                        class="text-left rounded-2xl p-4 border transition cursor-pointer {{ $active ? 'bg-indigo-600/20 border-indigo-400 ring-2 ring-indigo-500/30' : 'bg-[#111827] border-white/[0.07] hover:border-white/20' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="h-3 w-3 rounded-full shrink-0" style="background: {{ $pkg->color_hex }}"></span>
                            <span class="font-bold text-white text-sm">{{ $pkg->name }}</span>
                        </div>
                        <span class="font-mono text-base font-extrabold text-sky-400">{{ \App\Support\Formatters::rupiah($pkg->price_idr) }}</span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-1.5 text-[11px] text-slate-300">
                        <span class="px-2 py-0.5 rounded-lg bg-white/[0.06] font-mono">{{ $pkg->speedLabel() }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-white/[0.06]">{{ \App\Support\Formatters::duration($pkg->validity_seconds ?? $pkg->uptime_limit_seconds) }}</span>
                        <span class="px-2 py-0.5 rounded-lg {{ $pkg->available_stock > 0 ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300' }}">
                            Stok: {{ $pkg->available_stock > 0 ? $pkg->available_stock : 'Auto-Gen' }}
                        </span>
                    </div>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Right: Checkout & Sale Result --}}
    <div class="lg:col-span-5 space-y-4">
        <form wire:submit="confirmSale" class="rounded-2xl border border-white/[0.08] bg-[#111827] p-5 space-y-4">
            <div class="text-sm font-bold text-white">Konfirmasi Penjualan</div>

            @php $selectedPkg = $profiles->firstWhere('id', $selectedProfileId); @endphp
            @if ($selectedPkg)
                <div class="rounded-xl bg-[#0B101B] border border-indigo-500/30 p-3.5 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-bold text-white">{{ $selectedPkg->name }}</div>
                        <div class="text-[11px] text-slate-400">{{ \App\Support\Formatters::rupiah($selectedPkg->price_idr) }} × {{ $quantity }}</div>
                    </div>
                    <div class="font-mono text-lg font-extrabold text-emerald-400">
                        {{ \App\Support\Formatters::rupiah(max(0, ($selectedPkg->price_idr * $quantity) - $discountIdr)) }}
                    </div>
                </div>
            @else
                <div class="rounded-xl bg-[#0B101B] border border-white/[0.06] p-3.5 text-xs text-slate-400">
                    Pilih paket voucher di sebelah kiri.
                </div>
            @endif

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Jumlah</label>
                    <input type="number" wire:model.live="quantity" min="1" max="25" class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3 py-2 text-sm font-mono text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Metode Bayar</label>
                    <select wire:model="paymentMethod" class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3 py-2 text-sm text-white">
                        <option value="cash">Cash / Tunai</option>
                        <option value="bank_transfer">Transfer Bank</option>
                        <option value="qris_manual">QRIS Manual</option>
                        <option value="qris_auto">QRIS Otomatis</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Nama Pelanggan (Ops)</label>
                    <input type="text" wire:model="customerName" placeholder="Opsional" class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3 py-2 text-xs text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">No. WA (Ops)</label>
                    <input type="text" wire:model="customerPhone" placeholder="08xxx" class="w-full rounded-xl bg-[#0B101B] border border-white/10 px-3 py-2 text-xs text-white">
                </div>
            </div>

            <button type="submit" @disabled(! $selectedProfileId) wire:loading.attr="disabled"
                    class="w-full py-3 rounded-xl bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 disabled:opacity-40 text-white font-bold text-sm shadow-lg cursor-pointer">
                Terbitkan Voucher Sekarang
            </button>
        </form>

        @if ($lastSale)
            <div class="rounded-2xl border border-emerald-500/35 bg-emerald-950/20 p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xs font-bold text-emerald-300">Penjualan Berhasil</div>
                        <div class="font-mono text-xs text-slate-300">{{ $lastSale->sale_number }}</div>
                    </div>
                    <span class="font-mono text-sm font-bold text-white">{{ \App\Support\Formatters::rupiah($lastSale->gross_amount_idr) }}</span>
                </div>

                @foreach ($lastSale->items as $item)
                    @if ($item->voucher)
                        @php
                            $pass = $item->voucher->getPlainPassword();
                            $waText = urlencode("Voucher Wi-Fi {$lastSale->profile?->name}\nKode: {$item->voucher->username}\nPassword: {$pass}\nHarga: ".\App\Support\Formatters::rupiah($lastSale->unit_price_idr));
                        @endphp
                        <div class="rounded-xl bg-[#0B101B] border border-white/10 p-3 flex items-center justify-between gap-2">
                            <div>
                                <div class="font-mono text-lg font-black text-white">{{ $item->voucher->username }}</div>
                                @if ($pass !== $item->voucher->username)
                                    <div class="text-[11px] text-slate-400">Pass: <span class="font-mono text-sky-300">{{ $pass }}</span></div>
                                @endif
                                <div class="text-[10px] text-slate-500 uppercase">Sync: {{ $item->voucher->sync_status }}</div>
                            </div>
                            <div class="flex gap-1.5">
                                <button type="button" onclick="navigator.clipboard.writeText('{{ $item->voucher->username }}')" class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-[11px] font-semibold text-white cursor-pointer">Copy</button>
                                <a href="https://wa.me/{{ preg_replace('/\D+/', '', (string) $lastSale->customer_phone) }}?text={{ $waText }}" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-[11px] font-semibold text-white">WA</a>
                            </div>
                        </div>
                    @endif
                @endforeach

                <div class="flex flex-wrap gap-2 pt-1">
                    <a href="{{ route('hotspot.vouchers.print', ['sale_id' => $lastSale->id, 'format' => 'thermal58']) }}" target="_blank"
                       class="flex-1 text-center py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold">
                        Cetak Thermal 58mm
                    </a>
                    <a href="{{ route('hotspot.vouchers.print', ['sale_id' => $lastSale->id, 'format' => 'thermal80']) }}" target="_blank"
                       class="flex-1 text-center py-2 rounded-xl bg-white/10 hover:bg-white/15 text-slate-200 text-xs font-semibold">
                        Cetak 80mm
                    </a>
                </div>
            </div>
        @endif

        @if ($recentSales->isNotEmpty())
            <div class="rounded-2xl border border-white/[0.07] bg-[#111827] p-4 space-y-2">
                <div class="text-xs font-bold text-slate-300">Transaksi Terakhir Anda</div>
                @foreach ($recentSales as $rs)
                    <div class="flex items-center justify-between text-xs py-1.5 border-b border-white/[0.05] last:border-0">
                        <div>
                            <div class="font-mono text-slate-200">{{ $rs->sale_number }}</div>
                            <div class="text-[11px] text-slate-500">{{ $rs->profile?->name }} × {{ $rs->quantity }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-mono font-bold text-sky-400">{{ \App\Support\Formatters::rupiah($rs->gross_amount_idr) }}</div>
                            <a href="{{ route('hotspot.vouchers.print', ['sale_id' => $rs->id, 'format' => 'thermal58']) }}" target="_blank" class="text-[10px] text-indigo-400 hover:underline">Cetak Ulang</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
