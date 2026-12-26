<div class="space-y-6 text-xs">
    <div>
        <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Payment Gateway Configuration (QRIS)</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Semua API Key, Server Key & Signature Secret dienkripsi di database dan tidak pernah dikirim ke browser.</p>
    </div>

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

                    @if (in_array($editingGateway->provider, ['pixpayz', 'digitalpedia', 'generic_qris']))
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">Official API Endpoint URL</label><input type="url" wire:model="apiEndpoint" placeholder="https://..." class="noc-input w-full font-mono"></div>
                    @endif

                    @if ($editingGateway->provider === 'midtrans')
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">Server Key (Encrypted)</label><input type="password" wire:model="serverKey" placeholder="SB-Mid-server-... atau Mid-server-..." class="noc-input w-full font-mono"></div>
                    @elseif ($editingGateway->provider === 'manual_qris')
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">Static QRIS Payload String</label><textarea wire:model="staticQrisPayload" rows="2" class="noc-input w-full font-mono"></textarea></div>
                        <div class="sm:col-span-2"><label class="block font-semibold mb-1">URL Gambar QRIS Statis (Opsional)</label><input type="url" wire:model="qrisImageUrl" class="noc-input w-full font-mono"></div>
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
