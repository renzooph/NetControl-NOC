<div class="space-y-6 text-xs">
    <div>
        <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Payment Gateway Configuration (QRIS)</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Semua API Key, Server Key &amp; Webhook Secret dienkripsi di database dan tidak pernah dikirim ke browser.</p>
    </div>

    {{-- Active Payment Gateway Quick Switcher --}}
    <div class="noc-card p-5">
        <form wire:submit="saveActiveGateway" class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex-1 min-w-[240px]">
                <label class="block text-xs font-bold text-slate-900 dark:text-white mb-1">Active Payment Gateway (Web &amp; Telegram Bot)</label>
                <select wire:model="activeGatewayProvider" class="noc-input w-full">
                    <option value="meldapay">MeldaPay (QRIS Otomatis)</option>
                    <option value="manual_qris">Manual QRIS (Konfirmasi Admin)</option>
                    @foreach ($gateways->whereNotIn('provider', ['meldapay', 'manual_qris']) as $opt)
                        <option value="{{ $opt->provider }}">{{ $opt->display_name }}{{ $opt->live_configured ? '' : ' (Belum Dikonfigurasi)' }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Berlaku otomatis untuk Beli Voucher Web, Portal Member Keluarga, dan Telegram Bot.</p>
            </div>
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">
                Terapkan Gateway Aktif
            </button>
        </form>
    </div>

    {{-- Dedicated MeldaPay (QRIS Otomatis) Configuration Card --}}
    <div class="noc-card p-5 space-y-4 border-sky-500/30">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">MeldaPay (QRIS Otomatis)</h3>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $meldapayHasApiKey ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : 'bg-amber-500/15 text-amber-600 dark:text-amber-400' }}">
                        {{ $meldapayHasApiKey ? ($meldapayIsSandbox ? 'Sandbox Key (SBX_)' : 'Configured · Production') : 'Not Configured' }}
                    </span>
                    @if ($meldapayGateway?->is_default && $meldapayGateway?->is_active)
                        <span class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 text-[10px] font-bold">ACTIVE DEFAULT</span>
                    @endif
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Verifikasi pembayaran otomatis real-time via webhook HMAC-SHA256. Nominal transaksi Rp1.000 – Rp10.000.000.</p>
            </div>
        </div>

        <form wire:submit="saveMeldaPayConfig" class="grid md:grid-cols-2 gap-4">
            <div class="md:col-span-2">
                <label class="block font-semibold mb-1">MeldaPay Base URL</label>
                <input type="url" wire:model="meldapayBaseUrl" placeholder="https://meldapay.com" class="noc-input w-full font-mono">
                @error('meldapayBaseUrl') <span class="text-rose-500 text-[11px]">{{ $message }}</span> @enderror
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="font-semibold">MeldaPay API Key (X-API-Key)</label>
                    <span class="text-[10px] font-mono {{ $meldapayHasApiKey ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-500' }}">
                        {{ $meldapayHasApiKey ? 'Tersimpan Terenkripsi' : 'Belum Diisi' }}
                    </span>
                </div>
                <input type="password" wire:model="meldapayApiKey" placeholder="Biarkan kosong untuk mempertahankan API Key lama" autocomplete="new-password" class="noc-input w-full font-mono">
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="font-semibold">MeldaPay Webhook Secret (X-Signature)</label>
                    <span class="text-[10px] font-mono {{ $meldapayHasWebhookSecret ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-500' }}">
                        {{ $meldapayHasWebhookSecret ? 'Tersimpan Terenkripsi' : 'Belum Diisi' }}
                    </span>
                </div>
                <input type="password" wire:model="meldapayWebhookSecret" placeholder="Biarkan kosong untuk mempertahankan secret lama" autocomplete="new-password" class="noc-input w-full font-mono">
            </div>

            <div class="md:col-span-2" x-data="{ copied: false }">
                <label class="block font-semibold mb-1">Callback / Webhook URL (Salin ke Dashboard MeldaPay)</label>
                <div class="flex items-center gap-2">
                    <input type="text" readonly value="{{ $meldapayWebhookUrl }}" class="noc-input flex-1 font-mono text-[11px] bg-slate-100 dark:bg-white/[0.04]">
                    <button type="button"
                            @click="navigator.clipboard.writeText('{{ $meldapayWebhookUrl }}'); copied = true; setTimeout(() => copied = false, 2000)"
                            class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-white/[0.06] hover:bg-slate-50 font-bold cursor-pointer whitespace-nowrap">
                        <span x-show="!copied">Salin URL</span>
                        <span x-show="copied" x-cloak class="text-emerald-600">Tersalin!</span>
                    </button>
                </div>
            </div>

            <div class="md:col-span-2 flex flex-wrap items-center gap-2.5 pt-1">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">
                    Simpan Konfigurasi
                </button>
                <button type="button" wire:click="testMeldaPayBalance" wire:loading.attr="disabled"
                        class="px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold cursor-pointer">
                    <span wire:loading.remove wire:target="testMeldaPayBalance">Tes Koneksi &amp; Cek Saldo MeldaPay</span>
                    <span wire:loading wire:target="testMeldaPayBalance">Menghubungi MeldaPay...</span>
                </button>
            </div>
        </form>

        @if ($meldapayBalanceError)
            <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs text-rose-600 dark:text-rose-300 font-medium">
                {{ $meldapayBalanceError }}
            </div>
        @endif

        @if ($meldapayBalanceResult)
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold text-emerald-700 dark:text-emerald-300">✅ Koneksi MeldaPay Terverifikasi</div>
                    <div class="font-mono text-[11px] text-slate-600 dark:text-slate-300">
                        {{ $meldapayBalanceResult['username'] ?? '-' }} · {{ $meldapayBalanceResult['email'] ?? '-' }}
                    </div>
                </div>
                <div class="grid sm:grid-cols-3 gap-3 pt-1">
                    <div class="rounded-lg bg-white/80 dark:bg-slate-900/60 p-3 border border-emerald-500/20">
                        <div class="text-[10px] uppercase text-slate-500 font-semibold">Saldo Tersedia</div>
                        <div class="font-mono text-sm font-extrabold text-emerald-600 dark:text-emerald-400 mt-0.5">{{ \App\Support\Formatters::rupiah((int) ($meldapayBalanceResult['balance'] ?? 0)) }}</div>
                    </div>
                    <div class="rounded-lg bg-white/80 dark:bg-slate-900/60 p-3 border border-emerald-500/20">
                        <div class="text-[10px] uppercase text-slate-500 font-semibold">Saldo Pending</div>
                        <div class="font-mono text-sm font-extrabold text-amber-600 dark:text-amber-400 mt-0.5">{{ \App\Support\Formatters::rupiah((int) ($meldapayBalanceResult['pending_balance'] ?? 0)) }}</div>
                    </div>
                    <div class="rounded-lg bg-white/80 dark:bg-slate-900/60 p-3 border border-emerald-500/20">
                        <div class="text-[10px] uppercase text-slate-500 font-semibold">Total Saldo</div>
                        <div class="font-mono text-sm font-extrabold text-slate-900 dark:text-white mt-0.5">{{ \App\Support\Formatters::rupiah((int) ($meldapayBalanceResult['total_balance'] ?? 0)) }}</div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- All Registered Gateways Grid --}}
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($gateways as $gw)
            <div class="noc-card p-5 flex flex-col justify-between gap-4">
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $gw->display_name }}</div>
                            <div class="font-mono text-[11px] text-slate-400">{{ $gw->provider }} · {{ strtoupper($gw->environment) }}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $gw->live_configured ? ($gw->is_active ? 'bg-emerald-500/15 text-emerald-400' : 'bg-sky-500/15 text-sky-400') : 'bg-amber-500/15 text-amber-400' }}">
                            {{ $gw->live_configured ? ($gw->is_active ? 'Active' : 'Configured') : 'Not Configured' }}
                        </span>
                    </div>

                    @if ($gw->is_default)
                        <span class="inline-block px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 text-[10px] font-bold">DEFAULT GATEWAY</span>
                    @endif

                    <p class="text-[11px] text-slate-400">{{ $gw->config_notes }}</p>
                    <div class="font-mono text-[10px] text-slate-400 bg-slate-100 dark:bg-white/[0.04] p-2 rounded-lg break-all">
                        Webhook: {{ $gw->callback_url ?: url('/api/v1/webhooks/payment/'.$gw->provider) }}
                    </div>
                </div>

                <button type="button" wire:click="editGateway({{ $gw->id }})" class="w-full py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">
                    Konfigurasi Gateway
                </button>
            </div>
        @endforeach
    </div>

    @if ($editingGateway)
        <div class="fixed inset-0 z-50 bg-slate-950/75 flex items-center justify-center p-4 overflow-y-auto">
            <form wire:submit="saveGateway" class="w-full max-w-xl rounded-2xl bg-white dark:bg-[#111827] border border-white/10 p-6 space-y-3.5 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between items-center">
                    <h3 class="text-sm font-bold">Konfigurasi {{ $editingGateway->display_name }}</h3>
                    <button type="button" wire:click="$set('editingId', null)" class="text-slate-400 cursor-pointer">✕</button>
                </div>
                <p class="text-[11px] text-slate-400">Biarkan kolom secret kosong untuk mempertahankan kredensial terenkripsi yang sudah tersimpan.</p>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold mb-1">Environment</label>
                        <select wire:model="environment" class="noc-input w-full">
                            <option value="sandbox">Sandbox</option>
                            <option value="production">Production</option>
                        </select>
                    </div>
                    <div><label class="block font-semibold mb-1">Merchant ID / Code</label><input type="text" wire:model="merchantId" class="noc-input w-full font-mono"></div>

                    @if (in_array($editingGateway->provider, ['meldapay', 'pixpayz', 'digitalpedia', 'generic_qris']))
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">{{ $editingGateway->provider === 'meldapay' ? 'MeldaPay Base URL' : 'Official API Endpoint URL' }}</label><input type="url" wire:model="apiEndpoint" placeholder="https://meldapay.com" class="noc-input w-full font-mono"></div>
                    @endif

                    @if ($editingGateway->provider === 'midtrans')
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">Server Key (Encrypted)</label><input type="password" wire:model="serverKey" placeholder="SB-Mid-server-... atau Mid-server-..." class="noc-input w-full font-mono"></div>
                    @elseif ($editingGateway->provider === 'manual_qris')
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">Static QRIS Payload String</label><textarea wire:model="staticQrisPayload" rows="2" class="noc-input w-full font-mono"></textarea></div>
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">URL Gambar QRIS Statis (Opsional)</label><input type="url" wire:model="qrisImageUrl" class="noc-input w-full font-mono"></div>
                    @elseif ($editingGateway->provider === 'meldapay')
                        <div><label class="block font-semibold mb-1">MeldaPay API Key (Encrypted)</label><input type="password" wire:model="apiKey" class="noc-input w-full font-mono"></div>
                        <div><label class="block font-semibold mb-1">MeldaPay Webhook Secret (Encrypted)</label><input type="password" wire:model="signatureSecret" class="noc-input w-full font-mono"></div>
                    @else
                        <div><label class="block font-semibold mb-1">API Key (Encrypted)</label><input type="password" wire:model="apiKey" class="noc-input w-full font-mono"></div>
                        <div><label class="block font-semibold mb-1">Secret / Private Key (Encrypted)</label><input type="password" wire:model="secretKey" class="noc-input w-full font-mono"></div>
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">Webhook Signature Secret (Encrypted)</label><input type="password" wire:model="signatureSecret" class="noc-input w-full font-mono"></div>
                    @endif

                    <div><label class="block font-semibold mb-1">Min Transaksi (Rp)</label><input type="number" wire:model="minAmountIdr" class="noc-input w-full font-mono"></div>
                    <div><label class="block font-semibold mb-1">Max Transaksi (Rp)</label><input type="number" wire:model="maxAmountIdr" class="noc-input w-full font-mono"></div>
                    <div><label class="block font-semibold mb-1">Biaya Flat (Rp)</label><input type="number" wire:model="feeFlatIdr" class="noc-input w-full font-mono"></div>
                    <div><label class="block font-semibold mb-1">Biaya Persen (%)</label><input type="number" step="0.01" wire:model="feePercent" class="noc-input w-full font-mono"></div>
                </div>

                <div class="flex gap-5 pt-2">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="isActive"> Aktifkan Gateway</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="isDefault"> Jadikan Default QRIS</label>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-white/10">
                    <button type="button" wire:click="$set('editingId', null)" class="px-3.5 py-2 rounded-xl bg-white/10 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer">Simpan Konfigurasi</button>
                </div>
            </form>
        </div>
    @endif
</div>
