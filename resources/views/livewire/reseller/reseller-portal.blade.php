<div class="space-y-6">
    @if (! $reseller)
        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-6 text-sm text-amber-200">
            Akun Anda belum terhubung dengan profil Reseller. Hubungi administrator.
        </div>
    @else
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="noc-card p-4">
                <div class="text-xs text-slate-400">Saldo Wallet</div>
                <div class="font-mono text-lg font-extrabold text-emerald-400 mt-1">{{ \App\Support\Formatters::rupiah($stats['balance_idr']) }}</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-xs text-slate-400">Stok Inventaris</div>
                <div class="font-mono text-lg font-extrabold text-sky-400 mt-1">{{ $stats['stock_count'] }}</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-xs text-slate-400">Voucher Terjual</div>
                <div class="font-mono text-lg font-extrabold text-white mt-1">{{ $stats['total_sold'] }}</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-xs text-slate-400">Penjualan Hari Ini</div>
                <div class="font-mono text-lg font-extrabold text-indigo-400 mt-1">{{ \App\Support\Formatters::rupiah($stats['today_revenue']) }}</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-xs text-slate-400">Total Komisi</div>
                <div class="font-mono text-lg font-extrabold text-violet-400 mt-1">{{ \App\Support\Formatters::rupiah($stats['total_commission']) }}</div>
            </div>
        </div>

        <div class="grid lg:grid-cols-12 gap-6">
            <form wire:submit="sellVoucher" class="lg:col-span-5 noc-card p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Jual / Terbitkan Voucher</h2>
                    <span class="text-[11px] px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-400 font-semibold uppercase">{{ $reseller->model_type }}</span>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-400 mb-1">Paket Voucher (Harga Reseller)</label>
                    <select wire:model="selectedProfileId" class="noc-input w-full">
                        <option value="">-- Pilih Paket --</option>
                        @foreach ($profiles as $p)
                            <option value="{{ $p->id }}">{{ $p->name }} — {{ \App\Support\Formatters::rupiah($p->reseller_price_idr) }} (Jual: {{ \App\Support\Formatters::rupiah($p->price_idr) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-400 mb-1">Jumlah</label>
                    <input type="number" wire:model="quantity" min="1" max="20" class="noc-input w-full font-mono">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
                    Terbitkan Voucher
                </button>

                @if ($lastSale)
                    <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/30 p-3.5 space-y-2">
                        <div class="text-xs font-bold text-emerald-400">Berhasil: {{ $lastSale->sale_number }}</div>
                        @foreach ($lastSale->items as $it)
                            @if ($it->voucher)
                                <div class="font-mono text-sm font-bold text-white">{{ $it->voucher->username }}</div>
                            @endif
                        @endforeach
                        <a href="{{ route('hotspot.vouchers.print', ['sale_id' => $lastSale->id, 'format' => 'thermal58']) }}" target="_blank" class="inline-block text-xs text-indigo-400 underline">Cetak Thermal</a>
                    </div>
                @endif
            </form>

            <div class="lg:col-span-7 noc-card p-5 space-y-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Mutasi Saldo Wallet (Immutable Ledger)</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                            <tr>
                                <th class="text-left py-2">Waktu</th>
                                <th class="text-left py-2">Tipe</th>
                                <th class="text-right py-2">Nominal</th>
                                <th class="text-right py-2">Saldo Akhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                            @forelse ($transactions as $tx)
                                <tr>
                                    <td class="py-2 font-mono text-[11px] text-slate-400">{{ \App\Support\Formatters::jakartaTime($tx->transacted_at, 'd/m H:i') }}</td>
                                    <td class="py-2"><span class="uppercase font-semibold">{{ $tx->type }}</span> <span class="text-slate-400">— {{ $tx->description }}</span></td>
                                    <td class="py-2 text-right font-mono font-bold {{ $tx->amount_idr >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $tx->amount_idr >= 0 ? '+' : '' }}{{ \App\Support\Formatters::rupiah($tx->amount_idr) }}</td>
                                    <td class="py-2 text-right font-mono">{{ \App\Support\Formatters::rupiah($tx->balance_after_idr) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-slate-400">Belum ada mutasi saldo.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
