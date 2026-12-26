<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Daftar Voucher Hotspot</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Status Stok, Sinkronisasi MikroTik, dan Autentikasi dipisahkan untuk mencegah konflik.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if (! empty($selectedIds))
                <button type="button" wire:click="syncSelected" class="px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold cursor-pointer">
                    Sync Terpilih ({{ count($selectedIds) }})
                </button>
                <a href="{{ route('hotspot.vouchers.print', ['ids' => implode(',', $selectedIds), 'format' => 'grid']) }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold">
                    Cetak Terpilih
                </a>
            @endif
            <a href="{{ route('hotspot.generate') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold">+ Generate</a>
        </div>
    </div>

    <div class="noc-card p-4 flex flex-wrap gap-2.5 text-xs">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari kode voucher / comment..." class="noc-input flex-1 min-w-[180px]">
        <select wire:model.live="profileFilter" class="noc-input">
            <option value="">Semua Paket</option>
            @foreach ($profiles as $p)
                <option value="{{ $p->id }}">{{ $p->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="stockFilter" class="noc-input">
            <option value="all">Stok: Semua</option>
            <option value="available">Available</option>
            <option value="sold">Sold</option>
            <option value="revoked">Revoked</option>
        </select>
        <select wire:model.live="syncFilter" class="noc-input">
            <option value="all">Sync: Semua</option>
            <option value="generated">Generated</option>
            <option value="pending_sync">Pending Sync</option>
            <option value="synced">Synced</option>
            <option value="sync_failed">Sync Failed</option>
        </select>
        <select wire:model.live="authFilter" class="noc-input">
            <option value="all">Auth: Semua</option>
            <option value="unused">Unused</option>
            <option value="active">Active</option>
            <option value="expired">Expired</option>
            <option value="disabled">Disabled</option>
        </select>
    </div>

    <div class="noc-card overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                <tr>
                    <th class="p-3 text-left w-8">✓</th>
                    <th class="p-3 text-left">Voucher</th>
                    <th class="p-3 text-left">Paket & Harga</th>
                    <th class="p-3 text-left">Stok / Sync / Auth</th>
                    <th class="p-3 text-left">Masa Berlaku</th>
                    <th class="p-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                @forelse ($vouchers as $v)
                    <tr class="hover:bg-slate-50 dark:hover:bg-white/[0.02]">
                        <td class="p-3"><input type="checkbox" value="{{ $v->id }}" wire:model.live="selectedIds"></td>
                        <td class="p-3">
                            <div class="font-mono font-bold text-sm text-slate-900 dark:text-white">{{ $v->username }}</div>
                            <div class="text-[10px] text-slate-400">{{ $v->router?->name ?? '-' }} @if($v->mikrotik_user_id) · ID {{ $v->mikrotik_user_id }} @endif</div>
                        </td>
                        <td class="p-3">
                            <div class="font-semibold">{{ $v->profile?->name }}</div>
                            <div class="font-mono text-sky-500">{{ \App\Support\Formatters::rupiah($v->price_idr) }}</div>
                        </td>
                        <td class="p-3 space-x-1">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $v->stock_status === 'available' ? 'bg-emerald-500/15 text-emerald-400' : ($v->stock_status === 'sold' ? 'bg-indigo-500/15 text-indigo-400' : 'bg-rose-500/15 text-rose-400') }}">{{ $v->stock_status }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $v->sync_status === 'synced' ? 'bg-sky-500/15 text-sky-400' : ($v->sync_status === 'sync_failed' ? 'bg-rose-500/15 text-rose-400' : 'bg-amber-500/15 text-amber-400') }}">{{ $v->sync_status }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $v->auth_status === 'active' ? 'bg-emerald-500/15 text-emerald-400' : ($v->auth_status === 'expired' ? 'bg-slate-500/20 text-slate-400' : 'bg-violet-500/15 text-violet-400') }}">{{ $v->auth_status }}</span>
                        </td>
                        <td class="p-3 font-mono text-[11px] text-slate-400">
                            @if ($v->expires_at)
                                Exp: {{ \App\Support\Formatters::jakartaTime($v->expires_at, 'd/m H:i') }}
                            @else
                                {{ \App\Support\Formatters::duration($v->validity_seconds ?? $v->uptime_limit_seconds) }}
                            @endif
                        </td>
                        <td class="p-3 text-right space-x-1.5">
                            <button type="button" wire:click="syncSingle({{ $v->id }})" class="text-sky-400 hover:underline font-semibold cursor-pointer">Sync</button>
                            <button type="button" wire:click="toggleDisable({{ $v->id }})" class="text-amber-400 hover:underline font-semibold cursor-pointer">{{ $v->auth_status === 'disabled' ? 'Enable' : 'Disable' }}</button>
                            @if ($v->is_simulated && $v->auth_status === 'unused')
                                <button type="button" wire:click="simulateLogin({{ $v->id }})" class="text-emerald-400 hover:underline font-semibold cursor-pointer">Sim Login</button>
                            @endif
                            <a href="{{ route('hotspot.vouchers.print', ['ids' => $v->id, 'format' => 'thermal58']) }}" target="_blank" class="text-indigo-400 hover:underline font-semibold">Print</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-400">Tidak ada voucher ditemukan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $vouchers->links() }}</div>
</div>
