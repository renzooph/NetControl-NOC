<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">QoS & Stabilitas Jaringan (MikroTik RouterOS v7 Anti-Lag CAKE)</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Eliminasi bufferbloat pada jaringan 300 Mbps agar gaming, meeting WFH, dan streaming seluruh keluarga tetap bebas ping spike.</p>
        </div>
        <button type="button" wire:click="$set('confirmPushModal', true)" class="noc-btn-primary">
            <i data-lucide="send" class="w-3.5 h-3.5"></i>
            <span>Push Profil & Queue ke MikroTik</span>
        </button>
    </div>

    {{-- Health & Capacity Planner Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="noc-card p-4">
            <div class="text-slate-500">CAKE Ceiling Aman ({{ $plan['shaping_ratio_percent'] }}%)</div>
            <div class="font-mono text-xl font-extrabold text-sky-600 mt-1">{{ $plan['cake_download_mbps'] }} / {{ $plan['cake_upload_mbps'] }} Mbps</div>
            <div class="text-[11px] text-slate-500 mt-1">Dari ISP {{ $plan['isp_download_mbps'] }} / {{ $plan['isp_upload_mbps'] }} Mbps</div>
        </div>
        <div class="noc-card p-4">
            <div class="text-slate-500">Total Alokasi Keluarga Aktif</div>
            <div class="font-mono text-xl font-extrabold text-slate-900 dark:text-white mt-1">{{ $plan['total_subscribed_down_mbps'] }} Mbps</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ $plan['active_families_count'] }} keluarga · maks {{ $plan['total_max_devices'] }} perangkat</div>
        </div>
        <div class="noc-card p-4">
            <div class="text-slate-500">Rasio Oversubscription</div>
            <div class="font-mono text-xl font-extrabold text-slate-900 dark:text-white mt-1">1 : {{ $plan['oversubscription_ratio'] }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Ideal RT/RW Net &lt; 1 : 2.5</div>
        </div>
        <div class="noc-card p-4">
            <div class="text-slate-500">Indikator Stabilitas</div>
            <div class="mt-2 inline-block px-2.5 py-1 rounded-lg font-bold
                {{ $plan['health_color'] === 'emerald' ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400' : ($plan['health_color'] === 'sky' ? 'bg-sky-500/12 text-sky-700 dark:text-sky-400' : ($plan['health_color'] === 'amber' ? 'bg-amber-500/12 text-amber-700' : 'bg-rose-500/12 text-rose-700')) }}">
                {{ $plan['health_label'] }}
            </div>
        </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
        {{-- Interactive Allocation Controls --}}
        <form wire:submit="saveCapacity" class="lg:col-span-4 noc-card p-5 space-y-4">
            <h3 class="text-sm font-bold">Bandwidth Allocation Planner</h3>
            <div>
                <label class="block font-semibold mb-1">Target Router MikroTik</label>
                <select wire:model.live="routerId" class="noc-input">
                    @foreach ($routers as $r)
                        <option value="{{ $r->id }}">{{ $r->name }} ({{ strtoupper($r->driver) }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block font-semibold mb-1">ISP Download (Mbps)</label><input type="number" step="1" wire:model.live="ispDownloadMbps" class="noc-input font-mono"></div>
                <div><label class="block font-semibold mb-1">ISP Upload (Mbps)</label><input type="number" step="1" wire:model.live="ispUploadMbps" class="noc-input font-mono"></div>
            </div>
            <div>
                <label class="block font-semibold mb-1">CAKE Anti-Bufferbloat Cap: <strong class="font-mono text-sky-600">{{ $shapingRatioPercent }}%</strong></label>
                <input type="range" wire:model.live="shapingRatioPercent" min="75" max="95" class="w-full">
                <div class="text-[11px] text-slate-500">Disarankan 85–90% agar antrean modem ISP tidak pernah penuh.</div>
            </div>
            <div>
                <label class="block font-semibold mb-1">CAKE Diffserv Mode</label>
                <select wire:model.live="diffserv" class="noc-input">
                    <option value="diffserv4">diffserv4 (Prioritas Voice/Game + Video + Best Effort)</option>
                    <option value="besteffort">besteffort (Fairness murni triple-isolate)</option>
                </select>
            </div>

            <div class="rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 p-3 text-[11px] text-amber-800 dark:text-amber-300">
                <strong>Catatan FastTrack:</strong> Pastikan aturan <code>fasttrack-connection</code> di Firewall Filter dinonaktifkan untuk trafik WAN/LAN yang dikelola CAKE agar shaping berjalan 100%.
            </div>

            <button type="submit" class="noc-btn-primary w-full">Simpan Kapasitas ISP</button>
        </form>

        {{-- Generated RouterOS v7 CLI Script --}}
        <div class="lg:col-span-8 noc-card p-5 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold">RouterOS v7 Anti-Bufferbloat CAKE + Per-Family Script</h3>
                    <p class="text-[11px] text-slate-500">Salin ke WinBox Terminal atau gunakan tombol Push Profil via REST API.</p>
                </div>
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('cake-script').innerText)" class="noc-btn-secondary">
                    Salin Script
                </button>
            </div>
            <pre id="cake-script" class="rounded-xl bg-[#0F172A] text-sky-100 p-4 overflow-x-auto font-mono text-[11px] leading-relaxed">{{ $script }}</pre>
        </div>
    </div>

    @if ($confirmPushModal)
        <div class="noc-modal-backdrop">
            <div class="w-full max-w-md rounded-2xl bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/10 p-6 space-y-4">
                <h3 class="text-sm font-extrabold">Konfirmasi Push QoS & Profil ke MikroTik</h3>
                <p class="text-slate-600 dark:text-slate-400">
                    Sistem akan menyinkronkan profil <code>trinet-isolir</code> (1 Mbps), seluruh profil <strong>Paket Keluarga</strong> (dengan Burst), serta Global Queue Cap <strong>{{ $plan['cake_download_mbps'] }} / {{ $plan['cake_upload_mbps'] }} Mbps</strong> melalui REST API.
                </p>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('confirmPushModal', false)" class="noc-btn-secondary">Batal</button>
                    <button type="button" wire:click="pushToMikroTik" class="noc-btn-primary">Ya, Push Sekarang</button>
                </div>
            </div>
        </div>
    @endif
</div>
