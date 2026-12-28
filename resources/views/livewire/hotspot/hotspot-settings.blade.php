<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Pengaturan Hotspot, Walled Garden & Multi-Router</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Kelola Walled Garden terukur, template cetak voucher, rekonsiliasi router, dan daftar multi-router.</p>
        </div>
        <select wire:model.live="routerId" class="noc-input">
            @foreach ($routers as $r)
                <option value="{{ $r->id }}">{{ $r->name }} ({{ strtoupper($r->driver) }})</option>
            @endforeach
        </select>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
        {{-- Walled Garden --}}
        <div class="lg:col-span-7 noc-card p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold">Auto Configure Walled Garden</h3>
                    <p class="text-[11px] text-slate-400">Domain dibatasi spesifik (tanpa wildcard luas). Pastikan DNS, firewall & HTTPS juga terkonfigurasi.</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="autoConfigureWalledGarden" class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">Auto Configure</button>
                    <button type="button" wire:click="verifyWalledGarden" class="px-3 py-1.5 rounded-xl bg-slate-200 dark:bg-white/10 font-bold cursor-pointer">Verifikasi</button>
                </div>
            </div>

            <form wire:submit="addCustomDomain" class="flex gap-2">
                <input type="text" wire:model="customDomain" placeholder="Tambah domain spesifik (contoh: cdn.domain.id)" class="noc-input flex-1 font-mono">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-sky-600 text-white font-bold cursor-pointer">Tambah</button>
            </form>

            <table class="w-full">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="py-2 text-left">Domain</th>
                        <th class="py-2 text-left">Kategori</th>
                        <th class="py-2 text-left">Status</th>
                        <th class="py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($entries as $e)
                        <tr>
                            <td class="py-2 font-mono font-bold">{{ $e->domain }}</td>
                            <td class="py-2 uppercase text-[10px] text-slate-400">{{ $e->category }}</td>
                            <td class="py-2">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ in_array($e->sync_status, ['synced', 'simulated']) ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400' }}">{{ $e->sync_status }}</span>
                            </td>
                            <td class="py-2 text-right">
                                <button type="button" wire:click="removeWalledGarden({{ $e->id }})" class="text-rose-400 hover:underline cursor-pointer">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-5 text-center text-slate-400">Klik Auto Configure untuk mengisi domain Walled Garden.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Voucher Print & Branding Settings --}}
        <form wire:submit="saveBrandSettings" class="lg:col-span-5 noc-card p-5 space-y-3">
            <h3 class="text-sm font-bold">Template Cetak & QR Voucher</h3>
            <div><label class="block font-semibold mb-1">Nama Wi-Fi</label><input type="text" wire:model="wifiName" class="noc-input w-full"></div>
            <div><label class="block font-semibold mb-1">SSID</label><input type="text" wire:model="wifiSsid" class="noc-input w-full font-mono"></div>
            <div><label class="block font-semibold mb-1">URL Login Hotspot</label><input type="text" wire:model="loginUrl" class="noc-input w-full font-mono"></div>
            <div><label class="block font-semibold mb-1">Kontak Bantuan</label><input type="text" wire:model="supportContact" class="noc-input w-full"></div>
            <div>
                <label class="block font-semibold mb-1">Mode QR Voucher (Keamanan)</label>
                <select wire:model="qrMode" class="noc-input w-full">
                    <option value="portal_only">Portal URL Saja (Aman — Tanpa Kredensial di URL)</option>
                    <option value="mikrotik_login_url">Hotspot Login URL + Username (Tanpa Password)</option>
                </select>
            </div>
            <div><label class="block font-semibold mb-1">Petunjuk Login</label><textarea wire:model="loginInstructions" rows="2" class="noc-input w-full"></textarea></div>
            <div class="pt-2 border-t border-slate-200/70 dark:border-white/10 space-y-2.5">
                <div class="font-bold text-sky-600">Identitas Publik TRINET (KYC & Website)</div>
                <div><label class="block font-semibold mb-1">Alamat Operasional (Footer & KYC)</label><input type="text" wire:model="brandAddress" class="noc-input w-full"></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block font-semibold mb-1">WhatsApp Admin (628...)</label><input type="text" wire:model="brandSupportWa" class="noc-input w-full font-mono"></div>
                    <div><label class="block font-semibold mb-1">Email Resmi</label><input type="email" wire:model="brandSupportEmail" class="noc-input w-full font-mono"></div>
                </div>
                <div><label class="block font-semibold mb-1">Target Internet Probe (pisahkan koma)</label><input type="text" wire:model="probeTargets" placeholder="1.1.1.1,8.8.8.8" class="noc-input w-full font-mono"></div>
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white font-bold cursor-pointer">Simpan Pengaturan TRINET</button>
        </form>
    </div>

    {{-- Reconciliation & Multi-Router --}}
    <div class="grid lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 noc-card p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold">Sinkronisasi & Rekonsiliasi MikroTik</h3>
                <div class="flex gap-2">
                    <button type="button" wire:click="retryFailedSyncs" class="px-3 py-1.5 rounded-xl bg-amber-500/20 text-amber-300 font-bold cursor-pointer">Retry Failed Syncs</button>
                    <button type="button" wire:click="runReconcile" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white font-bold cursor-pointer">Rekonsiliasi Router</button>
                </div>
            </div>

            @if ($lastReconcile)
                <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/30 p-3 font-mono text-[11px]">
                    Router: {{ $lastReconcile['router_name'] }} · Cocok: {{ $lastReconcile['matched'] }} · Hilang di Router: {{ count($lastReconcile['missing_on_router']) }} · Orphan di Router: {{ count($lastReconcile['orphaned_on_router']) }} · ID Diperbaiki: {{ count($lastReconcile['id_repaired']) }}
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                        <tr><th class="py-1.5 text-left">Operasi</th><th class="py-1.5 text-left">Router</th><th class="py-1.5 text-left">Status</th><th class="py-1.5 text-right">Durasi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                        @forelse ($syncLogs as $log)
                            <tr>
                                <td class="py-1.5 font-mono">{{ $log->operation }}</td>
                                <td class="py-1.5">{{ $log->router?->name }}</td>
                                <td class="py-1.5 uppercase font-bold {{ $log->status === 'succeeded' ? 'text-emerald-400' : 'text-rose-400' }}">{{ $log->status }}</td>
                                <td class="py-1.5 text-right font-mono">{{ $log->duration_ms ? $log->duration_ms.' ms' : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-slate-400">Belum ada log sinkronisasi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <form wire:submit="addRouter" class="lg:col-span-5 noc-card p-5 space-y-3">
            <h3 class="text-sm font-bold">Tambah Router (Multi-Router Support)</h3>
            <p class="text-[11px] text-slate-400">Tambahkan node MikroTik tambahan (TLS verification aktif secara default; atur kredensial REST API di Router Management).</p>
            <div><label class="block font-semibold mb-1">Nama Router</label><input type="text" wire:model="newRouterName" placeholder="MikroTik RB750Gr3 Pos 2" class="noc-input w-full" required></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="block font-semibold mb-1">VPN / IP Host</label><input type="text" wire:model="newRouterHost" placeholder="10.70.0.5" class="noc-input w-full font-mono" required></div>
                <div><label class="block font-semibold mb-1">REST Port (HTTPS)</label><input type="number" wire:model="newRouterPort" class="noc-input w-full font-mono"></div>
            </div>
            <div>
                <label class="block font-semibold mb-1">Driver</label>
                <select wire:model="newRouterDriver" class="noc-input w-full">
                    <option value="mikrotik">MikroTik RouterOS v7 REST</option>
                    <option value="mock">Mock / Simulation</option>
                </select>
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">Tambah Router</button>
        </form>
    </div>
</div>
