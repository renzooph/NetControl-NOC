<div class="space-y-5 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Billing & Pelanggan Bulanan RT/RW Net</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Terintegrasi langsung dengan tabel Clients — dukung PPPoE, Static IP, Hotspot bulanan, tagihan & isolir otomatis.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach (['subscriptions' => 'Pelanggan & PPPoE', 'invoices' => 'Tagihan / Invoice', 'plans' => 'Paket Bulanan'] as $k => $lbl)
                <button type="button" wire:click="$set('tab', '{{ $k }}')" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer {{ $tab === $k ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-white/10' }}">{{ $lbl }}</button>
            @endforeach
            <button type="button" wire:click="$set('showSubModal', true)" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">+ Pelanggan Bulanan</button>
        </div>
    </div>

    @if ($tab === 'subscriptions')
        <div class="noc-card overflow-x-auto">
            <table class="w-full">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="p-3 text-left">Pelanggan</th>
                        <th class="p-3 text-left">Layanan / Username</th>
                        <th class="p-3 text-left">Paket</th>
                        <th class="p-3 text-left">Jatuh Tempo</th>
                        <th class="p-3 text-left">Status</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($subscriptions as $sub)
                        <tr>
                            <td class="p-3"><div class="font-bold">{{ $sub->client?->name }}</div><div class="text-[11px] text-slate-400">{{ $sub->address ?? $sub->client?->phone ?? '-' }}</div></td>
                            <td class="p-3"><span class="uppercase font-bold text-indigo-400">{{ $sub->service_type }}</span> · <span class="font-mono">{{ $sub->username ?? $sub->ip_address ?? '-' }}</span></td>
                            <td class="p-3">{{ $sub->plan?->name }} <div class="font-mono text-sky-400">{{ \App\Support\Formatters::rupiah((int) ($sub->plan?->price_idr ?? 0)) }}/bln</div></td>
                            <td class="p-3 font-mono">{{ $sub->next_due_date?->format('d M Y') ?? '-' }}</td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $sub->status === 'active' ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400' }}">{{ $sub->status }}</span></td>
                            <td class="p-3 text-right space-x-2">
                                <button type="button" wire:click="generateInvoice({{ $sub->id }})" class="text-sky-400 hover:underline font-semibold cursor-pointer">Buat Tagihan</button>
                                <button type="button" wire:click="toggleIsolate({{ $sub->id }})" class="text-amber-400 hover:underline font-semibold cursor-pointer">{{ $sub->status === 'isolated' ? 'Reaktivasi' : 'Isolir' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada pelanggan bulanan terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @elseif ($tab === 'invoices')
        <div class="noc-card overflow-x-auto">
            <table class="w-full">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="p-3 text-left">No. Invoice</th>
                        <th class="p-3 text-left">Pelanggan / Periode</th>
                        <th class="p-3 text-right">Total</th>
                        <th class="p-3 text-left">Jatuh Tempo</th>
                        <th class="p-3 text-left">Status</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($invoices as $inv)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $inv->invoice_number }}</td>
                            <td class="p-3"><div class="font-bold">{{ $inv->client?->name }}</div><div class="text-[11px] text-slate-400">{{ $inv->plan?->name }} · {{ $inv->billing_period }}</div></td>
                            <td class="p-3 text-right font-mono font-bold">{{ \App\Support\Formatters::rupiah($inv->total_idr) }}</td>
                            <td class="p-3 font-mono">{{ $inv->due_date?->format('d M Y') }}</td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $inv->status === 'paid' ? 'bg-emerald-500/15 text-emerald-400' : ($inv->status === 'overdue' ? 'bg-rose-500/15 text-rose-400' : 'bg-amber-500/15 text-amber-400') }}">{{ $inv->status }}</span></td>
                            <td class="p-3 text-right">
                                @if ($inv->status !== 'paid')
                                    <button type="button" wire:click="markPaid({{ $inv->id }})" class="text-emerald-400 hover:underline font-bold cursor-pointer">Tandai Lunas</button>
                                @else
                                    <span class="text-slate-400">Lunas</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada tagihan bulanan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="grid lg:grid-cols-12 gap-5">
            <form wire:submit="createPlan" class="lg:col-span-4 noc-card p-5 space-y-3">
                <h3 class="text-sm font-bold">Tambah Paket Bulanan</h3>
                <div><label class="block mb-1">Nama Paket</label><input type="text" wire:model="planName" placeholder="Home 25 Mbps" class="noc-input w-full" required></div>
                <div><label class="block mb-1">Kode</label><input type="text" wire:model="planCode" placeholder="PPPOE-25M" class="noc-input w-full font-mono uppercase" required></div>
                <div>
                    <label class="block mb-1">Tipe Layanan</label>
                    <select wire:model="planServiceType" class="noc-input w-full">
                        <option value="pppoe">PPPoE</option>
                        <option value="static_ip">Static IP</option>
                        <option value="hotspot">Hotspot Bulanan</option>
                    </select>
                </div>
                <div><label class="block mb-1">Harga Bulanan (Rp)</label><input type="number" wire:model="planPriceIdr" class="noc-input w-full font-mono" required></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block mb-1">DL (kbps)</label><input type="number" wire:model="planDownloadKbps" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">UL (kbps)</label><input type="number" wire:model="planUploadKbps" class="noc-input w-full font-mono"></div>
                </div>
                <div><label class="block mb-1">Profile MikroTik</label><input type="text" wire:model="planMikrotikProfile" class="noc-input w-full font-mono"></div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer">Simpan Paket</button>
            </form>

            <div class="lg:col-span-8 noc-card p-5 space-y-2">
                <h3 class="text-sm font-bold mb-2">Daftar Paket Bulanan</h3>
                @foreach ($plans as $pl)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/60 dark:border-white/[0.06] flex items-center justify-between">
                        <div>
                            <div class="font-bold">{{ $pl->name }} <span class="font-mono text-[10px] text-indigo-400 uppercase">({{ $pl->service_type }})</span></div>
                            <div class="text-[11px] text-slate-400">DL {{ $pl->download_kbps / 1000 }}M / UL {{ $pl->upload_kbps / 1000 }}M · Profile: {{ $pl->mikrotik_profile }}</div>
                        </div>
                        <div class="font-mono text-sm font-extrabold text-sky-400">{{ \App\Support\Formatters::rupiah($pl->price_idr) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($showSubModal)
        <div class="fixed inset-0 z-50 bg-slate-950/75 flex items-center justify-center p-4 overflow-y-auto">
            <form wire:submit="createSubscription" class="w-full max-w-xl rounded-2xl bg-white dark:bg-[#111827] border border-white/10 p-6 space-y-3">
                <h3 class="text-sm font-bold">Tambah Langganan Bulanan RT/RW Net</h3>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2">
                        <label class="block mb-1">Pilih Client Existing (atau kosongkan untuk buat baru)</label>
                        <select wire:model="clientId" class="noc-input w-full">
                            <option value="">-- Buat Client Baru --</option>
                            @foreach ($clients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone ?? 'No phone' }})</option>
                            @endforeach
                        </select>
                    </div>
                    @if (! $clientId)
                        <div><label class="block mb-1">Nama Pelanggan Baru</label><input type="text" wire:model="newClientName" class="noc-input w-full"></div>
                        <div><label class="block mb-1">No. HP / WA</label><input type="text" wire:model="newClientPhone" class="noc-input w-full"></div>
                    @endif
                    <div>
                        <label class="block mb-1">Paket Bulanan</label>
                        <select wire:model="planId" class="noc-input w-full" required>
                            @foreach ($plans as $pl)
                                <option value="{{ $pl->id }}">{{ $pl->name }} — {{ \App\Support\Formatters::rupiah($pl->price_idr) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block mb-1">Jenis Layanan</label>
                        <select wire:model="serviceType" class="noc-input w-full">
                            <option value="pppoe">PPPoE</option>
                            <option value="static_ip">Static IP</option>
                            <option value="hotspot">Hotspot</option>
                        </select>
                    </div>
                    <div><label class="block mb-1">Username PPPoE/Hotspot</label><input type="text" wire:model="username" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">Password</label><input type="text" wire:model="password" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">IP Address</label><input type="text" wire:model="ipAddress" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">Tanggal Jatuh Tempo (1–28)</label><input type="number" wire:model="dueDay" min="1" max="28" class="noc-input w-full font-mono"></div>
                    <div class="col-span-2"><label class="block mb-1">Alamat Pemasangan</label><input type="text" wire:model="address" class="noc-input w-full"></div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('showSubModal', false)" class="px-3.5 py-2 rounded-xl bg-white/10 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer">Simpan Langganan</button>
                </div>
            </form>
        </div>
    @endif
</div>
