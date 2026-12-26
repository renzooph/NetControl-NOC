<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Keuangan, Laba Rugi & Rekonsiliasi</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Omzet kotor dipisahkan tegas dari modal, biaya gateway, komisi, diskon, refund, dan data simulasi.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="$set('tab', 'profit')" class="px-3.5 py-2 rounded-xl font-bold cursor-pointer {{ $tab === 'profit' ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-white/10' }}">Laporan Profit</button>
            <button type="button" wire:click="$set('tab', 'reconciliation')" class="px-3.5 py-2 rounded-xl font-bold cursor-pointer {{ $tab === 'reconciliation' ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-white/10' }}">Rekonsiliasi</button>
            <a href="{{ $exportCsvUrl }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">Export CSV</a>
            <button type="button" onclick="window.print()" class="px-3.5 py-2 rounded-xl bg-slate-200 dark:bg-white/10 font-bold cursor-pointer">Print / PDF</button>
        </div>
    </div>

    @if ($tab === 'profit')
        <div class="noc-card p-4 flex flex-wrap items-center gap-2.5">
            @foreach (['today' => 'Hari Ini', 'week' => '7 Hari', 'month' => 'Bulan Ini', 'year' => 'Tahun Ini'] as $pKey => $pLbl)
                <button type="button" wire:click="applyPreset('{{ $pKey }}')" class="px-2.5 py-1.5 rounded-lg font-semibold cursor-pointer {{ $preset === $pKey ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-white/5' }}">{{ $pLbl }}</button>
            @endforeach
            <input type="date" wire:model.live="from" class="noc-input font-mono">
            <input type="date" wire:model.live="to" class="noc-input font-mono">
            <select wire:model.live="channel" class="noc-input">
                <option value="">Channel: Semua</option>
                <option value="admin">Admin</option>
                <option value="cashier">Kasir POS</option>
                <option value="reseller">Reseller</option>
                <option value="qris">QRIS</option>
            </select>
            <select wire:model.live="profileId" class="noc-input">
                <option value="">Paket: Semua</option>
                @foreach ($profiles as $p)
                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                @endforeach
            </select>
            <label class="inline-flex items-center gap-1.5 ml-auto cursor-pointer">
                <input type="checkbox" wire:model.live="includeSimulated">
                <span>Tampilkan Data Simulasi/Sandbox</span>
            </label>
        </div>

        @if (! $includeSimulated)
            <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/25 px-3.5 py-2 text-[11px] text-emerald-300">
                Mode Laporan Produksi: Transaksi Sandbox/Simulasi otomatis dikecualikan agar laporan keuangan akurat.
            </div>
        @endif

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="noc-card p-4">
                <div class="text-slate-400">Omzet Kotor Voucher</div>
                <div class="font-mono text-xl font-extrabold text-sky-400 mt-1">{{ \App\Support\Formatters::rupiah($report['gross_revenue_idr']) }}</div>
                <div class="text-[11px] text-slate-400 mt-1">{{ $report['vouchers_sold'] }} voucher · {{ $report['transactions_count'] }} transaksi</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-slate-400">Keuntungan Bersih</div>
                <div class="font-mono text-xl font-extrabold text-emerald-400 mt-1">{{ \App\Support\Formatters::rupiah($report['net_profit_idr']) }}</div>
                <div class="text-[11px] text-slate-400 mt-1">Setelah modal, fee, diskon & komisi</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-slate-400">Tagihan Bulanan Terbayar</div>
                <div class="font-mono text-xl font-extrabold text-indigo-400 mt-1">{{ \App\Support\Formatters::rupiah($report['billing_collected_idr']) }}</div>
                <div class="text-[11px] text-amber-400 mt-1">Piutang Aktif: {{ \App\Support\Formatters::rupiah($report['receivables_idr']) }}</div>
            </div>
            <div class="noc-card p-4">
                <div class="text-slate-400">Total Refund</div>
                <div class="font-mono text-xl font-extrabold text-rose-400 mt-1">{{ \App\Support\Formatters::rupiah($report['refund_total_idr']) }}</div>
                <div class="text-[11px] text-slate-400 mt-1">Komisi Reseller: {{ \App\Support\Formatters::rupiah($report['commission_idr']) }}</div>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-6">
            <div class="noc-card p-5 space-y-2.5">
                <h3 class="text-sm font-bold mb-2">Rincian Laba Rugi (P&L)</h3>
                <div class="flex justify-between py-1.5 border-b border-white/[0.06]"><span>Omzet Kotor (Gross)</span><strong class="font-mono">{{ \App\Support\Formatters::rupiah($report['gross_revenue_idr']) }}</strong></div>
                <div class="flex justify-between py-1.5 border-b border-white/[0.06] text-slate-400"><span>(-) Harga Modal</span><span class="font-mono">-{{ \App\Support\Formatters::rupiah($report['cost_amount_idr']) }}</span></div>
                <div class="flex justify-between py-1.5 border-b border-white/[0.06] text-slate-400"><span>(-) Biaya Payment Gateway</span><span class="font-mono">-{{ \App\Support\Formatters::rupiah($report['gateway_fee_idr']) }}</span></div>
                <div class="flex justify-between py-1.5 border-b border-white/[0.06] text-slate-400"><span>(-) Diskon</span><span class="font-mono">-{{ \App\Support\Formatters::rupiah($report['discount_idr']) }}</span></div>
                <div class="flex justify-between py-1.5 border-b border-white/[0.06] text-slate-400"><span>(-) Komisi Reseller</span><span class="font-mono">-{{ \App\Support\Formatters::rupiah($report['commission_idr']) }}</span></div>
                <div class="flex justify-between py-2 text-sm font-extrabold text-emerald-400"><span>Keuntungan Bersih (Net Profit)</span><span class="font-mono">{{ \App\Support\Formatters::rupiah($report['net_profit_idr']) }}</span></div>
            </div>

            <div class="noc-card p-5 space-y-2.5">
                <h3 class="text-sm font-bold mb-2">Performa per Channel Penjualan</h3>
                @forelse ($report['by_channel'] as $ch => $data)
                    <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03]">
                        <div>
                            <div class="uppercase font-bold">{{ $ch }}</div>
                            <div class="text-[11px] text-slate-400">{{ $data['tx_count'] }} transaksi · {{ $data['qty'] }} voucher</div>
                        </div>
                        <div class="text-right font-mono">
                            <div class="font-bold">{{ \App\Support\Formatters::rupiah($data['gross_idr']) }}</div>
                            <div class="text-[11px] text-emerald-400">Net: {{ \App\Support\Formatters::rupiah($data['net_idr']) }}</div>
                        </div>
                    </div>
                @empty
                    <div class="py-6 text-center text-slate-400">Belum ada penjualan pada periode ini.</div>
                @endforelse
            </div>
        </div>
    @else
        <div class="noc-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold">Hasil Rekonsiliasi Transaksi, Voucher, Gateway & Wallet</h3>
                <span class="px-3 py-1 rounded-full font-bold uppercase {{ $reconciliation['healthy'] ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400' }}">
                    {{ $reconciliation['healthy'] ? 'SEHAT · 0 SELISIH' : 'PERLU TINDAKAN' }}
                </span>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 font-mono">
                <div class="p-3 rounded-xl bg-white/[0.04]"><div>Paid Belum Fulfilled</div><strong class="text-lg">{{ $reconciliation['paid_not_fulfilled']->count() }}</strong></div>
                <div class="p-3 rounded-xl bg-white/[0.04]"><div>Sold Belum Sync Router</div><strong class="text-lg">{{ $reconciliation['sold_not_synced']->count() }}</strong></div>
                <div class="p-3 rounded-xl bg-white/[0.04]"><div>Selisih Ledger Wallet</div><strong class="text-lg">{{ count($reconciliation['wallet_discrepancies']) }}</strong></div>
                <div class="p-3 rounded-xl bg-white/[0.04]"><div>Fulfilled Tanpa Sale</div><strong class="text-lg">{{ $reconciliation['fulfilled_without_sale']->count() }}</strong></div>
            </div>
        </div>
    @endif
</div>
