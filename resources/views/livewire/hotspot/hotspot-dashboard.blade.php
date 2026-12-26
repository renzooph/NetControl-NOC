<div class="space-y-6" wire:poll.30s>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Hotspot & Voucher Operations</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Monitoring real-time pengguna Hotspot, stok voucher, dan performa penjualan.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="routerId" class="noc-input text-xs py-1.5">
                <option value="">Semua Router</option>
                @foreach ($routers as $r)
                    <option value="{{ $r->id }}">{{ $r->name }} ({{ strtoupper($r->driver) }})</option>
                @endforeach
            </select>
            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-white/[0.05] text-xs cursor-pointer">
                <input type="checkbox" wire:model.live="includeSimulated" class="rounded">
                <span>Sertakan Data Simulasi</span>
            </label>
            <button type="button" wire:click="refreshActive" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
                Sync Active Users
            </button>
        </div>
    </div>

    {{-- Top KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="noc-card p-4">
            <div class="text-xs text-slate-500 dark:text-slate-400">User Online Hotspot</div>
            <div class="font-mono text-2xl font-extrabold text-emerald-500 mt-1 tabular-nums">{{ $activeUsersCount }}</div>
            <div class="text-[11px] text-slate-400 mt-1">DL {{ \App\Support\Formatters::bytes($totalBytesOut) }} · UL {{ \App\Support\Formatters::bytes($totalBytesIn) }}</div>
        </div>
        <div class="noc-card p-4">
            <div class="text-xs text-slate-500 dark:text-slate-400">Omzet Hari Ini</div>
            <div class="font-mono text-2xl font-extrabold text-sky-500 mt-1 tabular-nums">{{ \App\Support\Formatters::rupiah($kpis['today_revenue_idr']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Kemarin: {{ \App\Support\Formatters::rupiah($kpis['yesterday_revenue_idr']) }}</div>
        </div>
        <div class="noc-card p-4">
            <div class="text-xs text-slate-500 dark:text-slate-400">Omzet Bulan Ini</div>
            <div class="font-mono text-2xl font-extrabold text-indigo-500 mt-1 tabular-nums">{{ \App\Support\Formatters::rupiah($kpis['month_revenue_idr']) }}</div>
            <div class="text-[11px] text-emerald-500 mt-1">Profit Bersih: {{ \App\Support\Formatters::rupiah($kpis['month_net_profit_idr']) }}</div>
        </div>
        <div class="noc-card p-4">
            <div class="text-xs text-slate-500 dark:text-slate-400">Stok Voucher Tersedia</div>
            <div class="font-mono text-2xl font-extrabold text-violet-500 mt-1 tabular-nums">{{ $kpis['vouchers_available'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Aktif: {{ $kpis['vouchers_active'] }} · Expired: {{ $kpis['vouchers_expired'] }}</div>
        </div>
    </div>

    {{-- Health Alerts Strip --}}
    @if ($pendingFulfillment > 0 || $syncFailedCount > 0)
        <div class="grid sm:grid-cols-2 gap-3">
            @if ($pendingFulfillment > 0)
                <a href="{{ route('hotspot.qris-orders') }}" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 flex items-center justify-between">
                    <div class="text-xs font-semibold text-amber-300">{{ $pendingFulfillment }} Pesanan QRIS Lunas menunggu aktivasi router</div>
                    <span class="text-xs font-bold text-amber-200">Proses →</span>
                </a>
            @endif
            @if ($syncFailedCount > 0)
                <a href="{{ route('hotspot.vouchers') }}" class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-4 flex items-center justify-between">
                    <div class="text-xs font-semibold text-rose-300">{{ $syncFailedCount }} Voucher gagal sinkron ke MikroTik</div>
                    <span class="text-xs font-bold text-rose-200">Retry →</span>
                </a>
            @endif
        </div>
    @endif

    {{-- Quick Actions & Top Packages --}}
    <div class="grid lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 noc-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Paket Terlaris</h3>
                <a href="{{ route('hotspot.packages') }}" class="text-xs text-indigo-500 hover:underline">Kelola Paket →</a>
            </div>
            <div class="space-y-2.5">
                @forelse ($topPackages as $row)
                    @php $prof = $profileMap->get($row->voucher_profile_id); @endphp
                    <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/60 dark:border-white/[0.05]">
                        <div class="flex items-center gap-2.5">
                            <span class="h-3 w-3 rounded-full" style="background: {{ $prof?->color_hex ?? '#4F46E5' }}"></span>
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-white">{{ $prof?->name ?? 'Paket #'.$row->voucher_profile_id }}</div>
                                <div class="text-[11px] text-slate-400">{{ $row->qty }} voucher terjual</div>
                            </div>
                        </div>
                        <div class="font-mono text-sm font-bold text-sky-500">{{ \App\Support\Formatters::rupiah((int) $row->gross) }}</div>
                    </div>
                @empty
                    <div class="text-xs text-slate-400 py-6 text-center">Belum ada transaksi penjualan voucher.</div>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-5 noc-card p-5 space-y-3">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Aksi Cepat Hotspot</h3>
            <div class="grid grid-cols-2 gap-2.5 text-xs font-semibold">
                <a href="{{ route('pos.index') }}" class="p-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-center">Buka Kasir / POS</a>
                <a href="{{ route('hotspot.generate') }}" class="p-3 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-center">Generate Voucher</a>
                <a href="{{ route('hotspot.active') }}" class="p-3 rounded-xl bg-slate-100 dark:bg-white/[0.06] hover:bg-slate-200 dark:hover:bg-white/[0.1] text-center">Active Users</a>
                <a href="{{ route('portal.buy') }}" target="_blank" class="p-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-center">Portal /buy QRIS ↗</a>
                <a href="{{ route('hotspot.portal') }}" class="p-3 rounded-xl bg-slate-100 dark:bg-white/[0.06] hover:bg-slate-200 dark:hover:bg-white/[0.1] text-center">Captive Portal ZIP</a>
                <a href="{{ route('hotspot.settings') }}" class="p-3 rounded-xl bg-slate-100 dark:bg-white/[0.06] hover:bg-slate-200 dark:hover:bg-white/[0.1] text-center">Walled Garden</a>
            </div>
            @if ($selectedRouter)
                <div class="pt-3 border-t border-slate-200/60 dark:border-white/[0.06] text-[11px] text-slate-400 space-y-1">
                    <div>Router Aktif: <strong class="text-slate-200">{{ $selectedRouter->name }}</strong> ({{ strtoupper($selectedRouter->driver) }})</div>
                    <div>Last Sync: <strong class="font-mono">{{ $selectedRouter->last_successful_sync_at ? \App\Support\Formatters::jakartaTime($selectedRouter->last_successful_sync_at) : 'Belum pernah' }}</strong></div>
                </div>
            @endif
        </div>
    </div>
</div>
