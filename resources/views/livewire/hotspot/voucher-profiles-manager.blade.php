<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Manajemen Paket Voucher</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Semua harga, durasi, kecepatan, kuota, dan profil MikroTik dapat dikonfigurasi bebas.</p>
        </div>
        @if (auth()->user()?->hasPermission('voucher.create'))
            <button type="button" wire:click="openCreate" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow cursor-pointer">
                + Tambah Paket Voucher
            </button>
        @endif
    </div>

    {{-- Modern Package Cards --}}
    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($profiles as $p)
            <div class="noc-card p-5 flex flex-col justify-between gap-4 {{ $p->is_archived ? 'opacity-60' : '' }}">
                <div class="space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="h-3 w-3 rounded-full" style="background: {{ $p->color_hex }}"></span>
                                <h3 class="font-bold text-slate-900 dark:text-white">{{ $p->name }}</h3>
                            </div>
                            <div class="font-mono text-[11px] text-slate-400 mt-0.5">{{ $p->code }} · profile: {{ $p->mikrotik_profile_name }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-mono text-base font-extrabold text-sky-500">{{ \App\Support\Formatters::rupiah($p->price_idr) }}</div>
                            <div class="text-[11px] text-emerald-500">Reseller: {{ \App\Support\Formatters::rupiah($p->reseller_price_idr) }}</div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-1.5 text-[11px]">
                        <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-white/[0.06] font-mono">{{ $p->speedLabel() }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-indigo-500/15 text-indigo-400 uppercase font-semibold">{{ $p->expiration_type }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-white/[0.06]">{{ \App\Support\Formatters::duration($p->validity_seconds ?? $p->uptime_limit_seconds) }}</span>
                        @if ($p->quota_limit_bytes)
                            <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-white/[0.06]">{{ round($p->quota_limit_bytes / 1048576) }} MB</span>
                        @endif
                        @if ($p->mac_binding)
                            <span class="px-2 py-0.5 rounded-lg bg-amber-500/15 text-amber-400">MAC Lock</span>
                        @endif
                        @if ($p->is_public_qris)
                            <span class="px-2 py-0.5 rounded-lg bg-emerald-500/15 text-emerald-400">QRIS Publik</span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-400 pt-1">
                        <span>Stok tersedia: <strong class="font-mono text-slate-200">{{ $p->available_count }}</strong></span>
                        <span>Sync: {{ $p->last_synced_at ? \App\Support\Formatters::jakartaTime($p->last_synced_at, 'd/m H:i') : 'Belum' }}</span>
                    </div>
                </div>

                <div class="flex flex-wrap gap-1.5 pt-3 border-t border-slate-200/60 dark:border-white/[0.06] text-xs">
                    <button type="button" wire:click="syncToMikroTik({{ $p->id }})" class="px-2.5 py-1.5 rounded-lg bg-sky-500/15 hover:bg-sky-500/25 text-sky-400 font-semibold cursor-pointer">Sync MikroTik</button>
                    <button type="button" wire:click="openEdit({{ $p->id }})" class="px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-white/[0.06] hover:bg-slate-200 dark:hover:bg-white/[0.12] font-semibold cursor-pointer">Edit</button>
                    <button type="button" wire:click="duplicate({{ $p->id }})" class="px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-white/[0.06] hover:bg-slate-200 dark:hover:bg-white/[0.12] font-semibold cursor-pointer">Duplikasi</button>
                    <button type="button" wire:click="toggleArchive({{ $p->id }})" class="px-2.5 py-1.5 rounded-lg bg-amber-500/15 text-amber-400 font-semibold cursor-pointer">{{ $p->is_archived ? 'Pulihkan' : 'Arsip' }}</button>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Create / Edit Modal --}}
    @if ($showModal)
        <div class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
            <form wire:submit="save" class="w-full max-w-2xl rounded-2xl bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/10 p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-bold">{{ $editingId ? 'Edit Paket Voucher' : 'Buat Paket Voucher Baru' }}</h3>
                    <button type="button" wire:click="$set('showModal', false)" class="text-slate-400 hover:text-white cursor-pointer">✕</button>
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5 text-xs">
                    <div>
                        <label class="block font-semibold mb-1">Nama Paket</label>
                        <input type="text" wire:model="name" class="noc-input w-full" required>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Kode Paket</label>
                        <input type="text" wire:model="code" class="noc-input w-full font-mono uppercase" required>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Harga Jual Normal (Rp)</label>
                        <input type="number" wire:model="price_idr" class="noc-input w-full font-mono" required>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Harga Reseller (Rp)</label>
                        <input type="number" wire:model="reseller_price_idr" class="noc-input w-full font-mono" required>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Harga Modal Opsional (Rp)</label>
                        <input type="number" wire:model="cost_price_idr" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Tipe Masa Berlaku</label>
                        <select wire:model="expiration_type" class="noc-input w-full">
                            <option value="validity">Validity Based (Sejak Login Pertama)</option>
                            <option value="uptime">Uptime Based (Akumulasi Pemakaian)</option>
                            <option value="hybrid">Hybrid (Uptime + Validity)</option>
                            <option value="quota">Data Quota</option>
                            <option value="combined">Combined (Uptime + Validity + Quota)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Download Rate (kbps)</label>
                        <input type="number" wire:model="rate_limit_download_kbps" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Upload Rate (kbps)</label>
                        <input type="number" wire:model="rate_limit_upload_kbps" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Masa Berlaku (Jam)</label>
                        <input type="number" wire:model="validity_hours" class="noc-input w-full font-mono" placeholder="Contoh: 24">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Batas Uptime (Jam)</label>
                        <input type="number" wire:model="uptime_hours" class="noc-input w-full font-mono" placeholder="Opsional">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Kuota Data (MB)</label>
                        <input type="number" wire:model="quota_mb" class="noc-input w-full font-mono" placeholder="Kosong = Unlimited">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Shared Users</label>
                        <input type="number" wire:model="shared_users" min="1" max="20" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Router Target</label>
                        <select wire:model="router_id" class="noc-input w-full">
                            @foreach ($routers as $r)
                                <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Nama Profile MikroTik</label>
                        <input type="text" wire:model="mikrotik_profile_name" class="noc-input w-full font-mono" placeholder="vc-1hari">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Warna Identitas</label>
                        <input type="color" wire:model="color_hex" class="h-9 w-20 rounded-lg bg-transparent border border-white/10">
                    </div>
                    <div class="flex flex-wrap items-center gap-4 pt-5">
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" wire:model="mac_binding"> MAC Binding</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" wire:model="is_active"> Aktif</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" wire:model="is_public_qris"> Tampil di /buy</label>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-200/60 dark:border-white/10">
                    <button type="button" wire:click="$set('showModal', false)" class="px-4 py-2 rounded-xl bg-slate-200 dark:bg-white/10 text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">Simpan Paket</button>
                </div>
            </form>
        </div>
    @endif
</div>
