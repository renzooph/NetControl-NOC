<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Member Keluarga & Tagihan Bulanan (Tempo Fleksibel)</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Kelola kode akses manual per rumah, tarif bulanan kustom, tanggal tempo individual (1–31), dan Soft-Isolir otomatis MikroTik.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="runBillingCheckNow" class="noc-btn-secondary">
                <i data-lucide="calendar-clock" class="w-3.5 h-3.5 text-sky-600"></i>
                <span>Jalankan Cek Tempo</span>
            </button>
            <button type="button" wire:click="openCreate" class="noc-btn-primary">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Tambah Member Keluarga</span>
            </button>
        </div>
    </div>

    {{-- Summary Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3.5">
        <div class="noc-card p-4"><div class="text-slate-500">Total Keluarga</div><div class="font-mono text-xl font-extrabold mt-1">{{ $summary['total'] }}</div></div>
        <div class="noc-card p-4"><div class="text-slate-500">Aktif Normal</div><div class="font-mono text-xl font-extrabold text-emerald-600 mt-1">{{ $summary['active'] }}</div></div>
        <div class="noc-card p-4"><div class="text-slate-500">Tempo / Tenggang</div><div class="font-mono text-xl font-extrabold text-amber-600 mt-1">{{ $summary['due_soon'] }}</div></div>
        <div class="noc-card p-4"><div class="text-slate-500">Terisolir</div><div class="font-mono text-xl font-extrabold text-rose-600 mt-1">{{ $summary['isolated'] }}</div></div>
        <div class="noc-card p-4"><div class="text-slate-500">Estimasi MRR / Bln</div><div class="font-mono text-lg font-extrabold text-sky-600 mt-1">{{ \App\Support\Formatters::rupiah($summary['mrr_idr']) }}</div></div>
    </div>

    {{-- Filter Bar --}}
    <div class="noc-card p-3.5 flex flex-wrap gap-2.5">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama keluarga, kode akses (KEL-BUDI), atau WA..." class="noc-input flex-1 min-w-[220px]">
        <select wire:model.live="statusFilter" class="noc-input w-auto">
            <option value="all">Semua Status</option>
            <option value="active">Aktif</option>
            <option value="due_soon">Mendekati Tempo (H-3)</option>
            <option value="grace_period">Masa Tenggang</option>
            <option value="isolated">Soft-Isolir / Blokir</option>
            <option value="suspended">Suspended</option>
        </select>
    </div>

    {{-- Family Table --}}
    <div class="noc-card overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr>
                    <th class="noc-table-th">Keluarga & Alamat</th>
                    <th class="noc-table-th">Kode Akses & Mode</th>
                    <th class="noc-table-th">Kecepatan & Perangkat</th>
                    <th class="noc-table-th">Tarif & Tanggal Tempo</th>
                    <th class="noc-table-th">Status</th>
                    <th class="noc-table-th text-right">Aksi Cepat</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-white/[0.05]">
                @forelse ($members as $m)
                    @php
                        $days = $m->daysUntilDue();
                        $badgeColor = match($m->status) {
                            'active' => 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400',
                            'due_soon' => 'bg-sky-500/12 text-sky-700 dark:text-sky-400',
                            'grace_period' => 'bg-amber-500/12 text-amber-700 dark:text-amber-400',
                            default => 'bg-rose-500/12 text-rose-700 dark:text-rose-400',
                        };
                    @endphp
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                        <td class="noc-table-td">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $m->family_name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $m->address_note ?: '-' }} · {{ $m->phone_wa ?: 'No WA' }}</div>
                        </td>
                        <td class="noc-table-td">
                            <div class="font-mono font-bold text-slate-900 dark:text-white">{{ $m->access_code }}</div>
                            <div class="text-[10px] text-slate-500 uppercase">{{ str_replace('_', ' ', $m->connection_mode) }} {{ $m->mac_cookie_enabled ? '· MAC Cookie' : '' }}</div>
                        </td>
                        <td class="noc-table-td font-mono">
                            <div class="font-bold text-sky-600 dark:text-sky-400">{{ $m->speedLabel() }}</div>
                            <div class="text-[11px] text-slate-500">Maks {{ $m->max_devices }} perangkat</div>
                        </td>
                        <td class="noc-table-td font-mono">
                            <div class="font-bold text-slate-900 dark:text-white">{{ \App\Support\Formatters::rupiah($m->monthly_price_idr) }}</div>
                            <div class="text-[11px] {{ $days < 0 ? 'text-rose-600 font-bold' : ($days <= 3 ? 'text-amber-600 font-semibold' : 'text-slate-500') }}">
                                Tempo: {{ $m->next_due_date?->format('d M Y') }} (tgl {{ $m->billing_day }})
                            </div>
                        </td>
                        <td class="noc-table-td">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $badgeColor }}">{{ str_replace('_', ' ', $m->status) }}</span>
                        </td>
                        <td class="noc-table-td text-right space-x-1.5 whitespace-nowrap">
                            <button type="button" wire:click="markPaidNow({{ $m->id }}, 'cash')" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">Lunas</button>
                            @if ($m->phone_wa)
                                <a href="{{ $billingService->buildWhatsappReminderUrl($m) }}" target="_blank" class="px-2 py-1 rounded-lg bg-sky-500/12 text-sky-700 dark:text-sky-300 font-semibold">WA</a>
                            @endif
                            <button type="button" wire:click="syncMember({{ $m->id }})" class="text-sky-600 hover:underline font-semibold cursor-pointer">Sync</button>
                            <button type="button" wire:click="openEdit({{ $m->id }})" class="text-slate-600 dark:text-slate-300 hover:underline font-semibold cursor-pointer">Edit</button>
                            @if ($m->status !== 'isolated')
                                <button type="button" wire:click="isolateNow({{ $m->id }})" class="text-rose-600 hover:underline font-semibold cursor-pointer">Isolir</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada data member keluarga.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Create / Edit Modal --}}
    @if ($showModal)
        <div class="noc-modal-backdrop">
            <form wire:submit="save" class="w-full max-w-2xl rounded-2xl bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/10 p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/10 pb-3">
                    <h3 class="text-sm font-extrabold">{{ $editingId ? 'Edit Member Keluarga' : 'Tambah Member Keluarga Baru' }}</h3>
                    <button type="button" wire:click="$set('showModal', false)" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div><label class="block font-semibold mb-1">Nama Keluarga</label><input type="text" wire:model="family_name" placeholder="Keluarga Pak Budi" class="noc-input" required></div>
                    <div><label class="block font-semibold mb-1">No. WhatsApp</label><input type="text" wire:model="phone_wa" placeholder="62812..." class="noc-input font-mono"></div>
                    <div class="sm:col-span-2"><label class="block font-semibold mb-1">Catatan Alamat / Rumah</label><input type="text" wire:model="address_note" placeholder="Blok A No. 01" class="noc-input"></div>

                    <div>
                        <label class="block font-semibold mb-1">Kode Akses Manual (Bebas Diedit)</label>
                        <div class="flex gap-1.5">
                            <input type="text" wire:model="access_code" placeholder="KEL-BUDI" class="noc-input font-mono uppercase" required>
                            <button type="button" wire:click="generateSuggestedCode" class="px-2.5 rounded-xl bg-slate-100 dark:bg-white/10 font-semibold cursor-pointer">Auto</button>
                        </div>
                    </div>
                    <div><label class="block font-semibold mb-1">Password (Kosong = sama kode)</label><input type="text" wire:model="plain_password" placeholder="Opsional" class="noc-input font-mono"></div>

                    <div>
                        <label class="block font-semibold mb-1">Mode Koneksi</label>
                        <select wire:model="connection_mode" class="noc-input">
                            <option value="hotspot_multi_user">Hotspot Multi-Device (Shared Users)</option>
                            <option value="pppoe">PPPoE Router Rumahan</option>
                            <option value="static_queue">Static IP Queue</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Preset Paket Keluarga</label>
                        <select wire:model.live="family_package_id" class="noc-input">
                            <option value="">-- Custom Manual --</option>
                            @foreach ($packages as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->speedLabel() }} · {{ \App\Support\Formatters::rupiah($p->monthly_price_idr) }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div><label class="block font-semibold mb-1">Tarif Bulanan Kustom (Rp)</label><input type="number" wire:model="monthly_price_idr" class="noc-input font-mono" required></div>
                    <div><label class="block font-semibold mb-1">Maksimal Perangkat (2–20)</label><input type="number" wire:model="max_devices" min="1" max="20" class="noc-input font-mono" required></div>

                    <div><label class="block font-semibold mb-1">Override Download (Mbps, Opsional)</label><input type="number" step="0.5" wire:model="custom_download_mbps" placeholder="Ikut paket" class="noc-input font-mono"></div>
                    <div><label class="block font-semibold mb-1">Override Upload (Mbps, Opsional)</label><input type="number" step="0.5" wire:model="custom_upload_mbps" placeholder="Ikut paket" class="noc-input font-mono"></div>

                    <div><label class="block font-semibold mb-1">Tanggal Tempo Bulanan (1–31)</label><input type="number" wire:model="billing_day" min="1" max="31" class="noc-input font-mono" required></div>
                    <div><label class="block font-semibold mb-1">Tanggal Jatuh Tempo Berikutnya</label><input type="date" wire:model="next_due_date" class="noc-input font-mono" required></div>

                    <div><label class="block font-semibold mb-1">Masa Tenggang (Hari)</label><input type="number" wire:model="grace_period_days" min="0" max="30" class="noc-input font-mono"></div>
                    <div>
                        <label class="block font-semibold mb-1">Mode Isolir Lewat Tempo</label>
                        <select wire:model="isolation_mode" class="noc-input">
                            <option value="soft_throttle">Soft-Isolir (1 Mbps + Portal Tagihan)</option>
                            <option value="hard_block">Hard-Block (Nonaktifkan User)</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2 flex items-center justify-between pt-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model="mac_cookie_enabled" class="rounded">
                            <span>Aktifkan MAC Cookie (Auto-Login perangkat keluarga tanpa login ulang)</span>
                        </label>
                    </div>
                </div>

                <div class="flex justify-between items-center pt-3 border-t border-slate-100 dark:border-white/10">
                    @if ($editingId)
                        <button type="button" wire:click="deleteMember({{ $editingId }})" wire:confirm="Hapus data member keluarga ini?" class="text-rose-600 font-semibold cursor-pointer">Hapus Member</button>
                    @else
                        <span></span>
                    @endif
                    <div class="flex gap-2">
                        <button type="button" wire:click="$set('showModal', false)" class="noc-btn-secondary">Batal</button>
                        <button type="submit" class="noc-btn-primary">Simpan & Sync MikroTik</button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</div>
