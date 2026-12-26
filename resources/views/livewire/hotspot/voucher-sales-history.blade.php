<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Riwayat Penjualan Voucher</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Audit penjualan Admin, Kasir POS, Reseller, dan QRIS Otomatis.</p>
        </div>
        <div class="flex gap-2 text-xs">
            <select wire:model.live="channelFilter" class="noc-input">
                <option value="all">Channel: Semua</option>
                <option value="admin">Admin</option>
                <option value="cashier">Kasir POS</option>
                <option value="reseller">Reseller</option>
                <option value="qris">QRIS Self-Service</option>
            </select>
            <select wire:model.live="statusFilter" class="noc-input">
                <option value="all">Status: Semua</option>
                <option value="completed">Completed</option>
                <option value="refunded">Refunded</option>
            </select>
        </div>
    </div>

    <div class="noc-card overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                <tr>
                    <th class="p-3 text-left">No. Transaksi</th>
                    <th class="p-3 text-left">Paket / Kode</th>
                    <th class="p-3 text-left">Channel / Metode</th>
                    <th class="p-3 text-right">Omzet / Profit</th>
                    <th class="p-3 text-left">Status</th>
                    <th class="p-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                @forelse ($sales as $s)
                    <tr>
                        <td class="p-3">
                            <div class="font-mono font-bold">{{ $s->sale_number }}</div>
                            <div class="text-[11px] text-slate-400">{{ \App\Support\Formatters::jakartaTime($s->sold_at) }}</div>
                        </td>
                        <td class="p-3">
                            <div class="font-semibold">{{ $s->profile?->name }} × {{ $s->quantity }}</div>
                            <div class="font-mono text-[11px] text-sky-400">{{ $s->items->pluck('voucher.username')->filter()->take(3)->implode(', ') }}</div>
                        </td>
                        <td class="p-3">
                            <span class="uppercase font-bold">{{ $s->channel }}</span> · {{ $s->payment_method }}
                            <div class="text-[11px] text-slate-400">{{ $s->reseller?->business_name ?? $s->seller?->name ?? 'Self-Service' }}</div>
                        </td>
                        <td class="p-3 text-right font-mono">
                            <div class="font-bold">{{ \App\Support\Formatters::rupiah($s->gross_amount_idr) }}</div>
                            <div class="text-[11px] text-emerald-400">Net: {{ \App\Support\Formatters::rupiah($s->net_profit_idr) }}</div>
                        </td>
                        <td class="p-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $s->status === 'completed' ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400' }}">{{ $s->status }}</span>
                            @if ($s->is_simulated)
                                <span class="px-1.5 py-0.5 rounded text-[10px] bg-amber-500/15 text-amber-400 font-bold">SIM</span>
                            @endif
                        </td>
                        <td class="p-3 text-right space-x-2">
                            <a href="{{ route('hotspot.vouchers.print', ['sale_id' => $s->id, 'format' => 'thermal58']) }}" target="_blank" class="text-indigo-400 hover:underline font-semibold">Cetak</a>
                            @if ($s->status === 'completed' && auth()->user()?->hasPermission('payment.refund'))
                                <button type="button" wire:click="openRefund({{ $s->id }})" class="text-rose-400 hover:underline font-semibold cursor-pointer">Refund</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada penjualan voucher.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $sales->links() }}</div>

    @if ($refundSaleId)
        <div class="fixed inset-0 z-50 bg-slate-950/75 flex items-center justify-center p-4">
            <form wire:submit="confirmRefund" class="w-full max-w-md rounded-2xl bg-white dark:bg-[#111827] border border-white/10 p-5 space-y-4 text-xs">
                <h3 class="text-sm font-bold text-rose-400">Konfirmasi Refund & Revoke Voucher</h3>
                <p class="text-slate-400">Voucher dalam transaksi ini akan dicabut dan dinonaktifkan di router MikroTik. Saldo reseller akan dikembalikan jika dibayar via wallet.</p>
                <div>
                    <label class="block font-semibold mb-1">Alasan Refund</label>
                    <input type="text" wire:model="refundReason" class="noc-input w-full" placeholder="Contoh: Salah pilih paket" required>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('refundSaleId', null)" class="px-3.5 py-2 rounded-xl bg-white/10 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold cursor-pointer">Konfirmasi Refund</button>
                </div>
            </form>
        </div>
    @endif
</div>
