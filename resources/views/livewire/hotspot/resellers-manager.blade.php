<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Reseller & Distributor Voucher</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Kelola saldo wallet ledger (Prepaid) dan distribusi stok fisik/digital (Stock Distribution).</p>
        </div>
        <button type="button" wire:click="$set('showCreateModal', true)" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
            + Tambah Reseller
        </button>
    </div>

    <div class="noc-card overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                <tr>
                    <th class="p-3 text-left">Reseller</th>
                    <th class="p-3 text-left">Model / Komisi</th>
                    <th class="p-3 text-right">Saldo Wallet</th>
                    <th class="p-3 text-right">Stok Inventaris</th>
                    <th class="p-3 text-left">Status</th>
                    <th class="p-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                @forelse ($resellers as $r)
                    <tr>
                        <td class="p-3">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $r->business_name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $r->user?->email }} · {{ $r->phone ?? '-' }}</div>
                        </td>
                        <td class="p-3">
                            <span class="uppercase font-semibold">{{ $r->model_type }}</span>
                            <div class="text-[11px] text-slate-400">Komisi: {{ $r->commission_percent }}% · Kredit: {{ \App\Support\Formatters::rupiah($r->credit_limit_idr) }}</div>
                        </td>
                        <td class="p-3 text-right font-mono font-bold text-emerald-400">{{ \App\Support\Formatters::rupiah((int) ($r->wallet?->balance_idr ?? 0)) }}</td>
                        <td class="p-3 text-right font-mono font-bold text-sky-400">{{ $r->stock_count }}</td>
                        <td class="p-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $r->is_active ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400' }}">
                                {{ $r->is_active ? 'Active' : 'Disabled' }}
                            </span>
                        </td>
                        <td class="p-3 text-right space-x-2">
                            <button type="button" wire:click="$set('walletResellerId', {{ $r->id }})" class="text-emerald-400 hover:underline font-bold cursor-pointer">Wallet</button>
                            <button type="button" wire:click="$set('distributeResellerId', {{ $r->id }})" class="text-sky-400 hover:underline font-bold cursor-pointer">Kirim Stok</button>
                            <button type="button" wire:click="toggleActive({{ $r->id }})" class="text-amber-400 hover:underline cursor-pointer">{{ $r->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada reseller terdaftar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 bg-slate-950/75 flex items-center justify-center p-4">
            <form wire:submit="createReseller" class="w-full max-w-lg rounded-2xl bg-white dark:bg-[#111827] border border-white/10 p-6 space-y-3 text-xs">
                <h3 class="text-sm font-bold">Buat Akun Reseller Baru</h3>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="block mb-1">Nama Pemilik</label><input type="text" wire:model="name" class="noc-input w-full" required></div>
                    <div><label class="block mb-1">Nama Usaha / Konter</label><input type="text" wire:model="businessName" class="noc-input w-full" required></div>
                    <div><label class="block mb-1">Email Login</label><input type="email" wire:model="email" class="noc-input w-full" required></div>
                    <div><label class="block mb-1">Password Awal (≥10 char)</label><input type="password" wire:model="password" class="noc-input w-full" required></div>
                    <div><label class="block mb-1">No. HP / WA</label><input type="text" wire:model="phone" class="noc-input w-full"></div>
                    <div>
                        <label class="block mb-1">Model Bisnis</label>
                        <select wire:model="modelType" class="noc-input w-full">
                            <option value="prepaid">Prepaid (Deposit Saldo)</option>
                            <option value="stock_distribution">Stock Distribution</option>
                            <option value="hybrid">Hybrid</option>
                        </select>
                    </div>
                    <div><label class="block mb-1">Komisi (%)</label><input type="number" step="0.5" wire:model="commissionPercent" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">Batas Kredit (Rp)</label><input type="number" wire:model="creditLimitIdr" class="noc-input w-full font-mono"></div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('showCreateModal', false)" class="px-3.5 py-2 rounded-xl bg-white/10 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer">Simpan Reseller</button>
                </div>
            </form>
        </div>
    @endif

    @if ($walletResellerId)
        <div class="fixed inset-0 z-50 bg-slate-950/75 flex items-center justify-center p-4">
            <form wire:submit="submitWalletAction" class="w-full max-w-md rounded-2xl bg-white dark:bg-[#111827] border border-white/10 p-6 space-y-3 text-xs">
                <h3 class="text-sm font-bold">Transaksi Wallet Reseller</h3>
                <div>
                    <label class="block mb-1">Jenis Mutasi</label>
                    <select wire:model="walletType" class="noc-input w-full">
                        <option value="deposit">Deposit / Top Up (+)</option>
                        <option value="adjustment">Penyesuaian Saldo (+)</option>
                        <option value="withdrawal">Penarikan / Withdrawal (-)</option>
                    </select>
                </div>
                <div><label class="block mb-1">Nominal (Rp)</label><input type="number" wire:model="walletAmountIdr" min="1000" class="noc-input w-full font-mono" required></div>
                <div><label class="block mb-1">Keterangan</label><input type="text" wire:model="walletDescription" class="noc-input w-full" required></div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('walletResellerId', null)" class="px-3.5 py-2 rounded-xl bg-white/10 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold cursor-pointer">Proses Mutasi</button>
                </div>
            </form>
        </div>
    @endif

    @if ($distributeResellerId)
        <div class="fixed inset-0 z-50 bg-slate-950/75 flex items-center justify-center p-4">
            <form wire:submit="submitDistributeStock" class="w-full max-w-md rounded-2xl bg-white dark:bg-[#111827] border border-white/10 p-6 space-y-3 text-xs">
                <h3 class="text-sm font-bold">Distribusi Stok Voucher ke Reseller</h3>
                <div>
                    <label class="block mb-1">Paket Voucher</label>
                    <select wire:model="distributeProfileId" class="noc-input w-full" required>
                        <option value="">-- Pilih Paket --</option>
                        @foreach ($profiles as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="block mb-1">Jumlah Voucher</label><input type="number" wire:model="distributeQty" min="1" max="200" class="noc-input w-full font-mono" required></div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('distributeResellerId', null)" class="px-3.5 py-2 rounded-xl bg-white/10 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-sky-600 text-white font-bold cursor-pointer">Distribusi Stok</button>
                </div>
            </form>
        </div>
    @endif
</div>
