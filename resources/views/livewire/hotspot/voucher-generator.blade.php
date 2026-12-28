<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Voucher Generator & Mikhmon Importer</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Generate 1–500 voucher unik per batch atau migrasi dari CSV Mikhmon tanpa menghapus data router.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="$set('tab', 'generate')" class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $tab === 'generate' ? 'bg-[#0F172A] text-white' : 'bg-slate-200 dark:bg-white/10' }}">
                Generate Batch
            </button>
            <button type="button" wire:click="$set('tab', 'manual')" class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $tab === 'manual' ? 'bg-[#0F172A] text-white' : 'bg-slate-200 dark:bg-white/10' }}">
                Buat Kode Manual / Custom
            </button>
            <button type="button" wire:click="$set('tab', 'import')" class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $tab === 'import' ? 'bg-[#0F172A] text-white' : 'bg-slate-200 dark:bg-white/10' }}">
                Import CSV / Mikhmon
            </button>
        </div>
    </div>

    @if ($tab === 'generate')
        <div class="grid lg:grid-cols-12 gap-6">
            <form wire:submit="generate" class="lg:col-span-5 noc-card p-5 space-y-4 text-xs">
                <h3 class="text-sm font-bold">Parameter Generator</h3>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2">
                        <label class="block font-semibold mb-1">Paket Voucher</label>
                        <select wire:model="profileId" class="noc-input w-full" required>
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} — {{ \App\Support\Formatters::rupiah($p->price_idr) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="block font-semibold mb-1">Target Router</label>
                        <select wire:model="routerId" class="noc-input w-full">
                            @foreach ($routers as $r)
                                <option value="{{ $r->id }}">{{ $r->name }} ({{ strtoupper($r->driver) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Jumlah (1–500)</label>
                        <input type="number" wire:model="quantity" min="1" max="500" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Prefix</label>
                        <input type="text" wire:model="prefix" maxlength="10" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Panjang Kode (6–12)</label>
                        <input type="number" wire:model="codeLength" min="6" max="12" class="noc-input w-full font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Karakter</label>
                        <select wire:model="charsetType" class="noc-input w-full">
                            <option value="alphanumeric">Alfanumerik</option>
                            <option value="numeric">Angka Saja</option>
                            <option value="lowercase">Huruf Kecil</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="block font-semibold mb-1">Mode Password</label>
                        <select wire:model="passwordMode" class="noc-input w-full">
                            <option value="same_as_username">Username & Password Sama (Praktis)</option>
                            <option value="random">Password Acak Terpisah (Aman)</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="block font-semibold mb-1">Comment Opsional</label>
                        <input type="text" wire:model="comment" placeholder="Contoh: Stok Warung RT 03" class="noc-input w-full">
                    </div>
                    <div class="col-span-2">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model="syncToRouter">
                            <span>Langsung antrekan sinkronisasi ke MikroTik</span>
                        </label>
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" wire:click="buildPreview" class="px-3.5 py-2.5 rounded-xl bg-slate-200 dark:bg-white/10 font-bold cursor-pointer">Preview</button>
                    <button type="submit" wire:loading.attr="disabled" class="flex-1 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">
                        Generate Voucher
                    </button>
                </div>

                @if (! empty($previewCodes))
                    <div class="rounded-xl bg-slate-900/60 border border-white/10 p-3 space-y-1">
                        <div class="text-[11px] text-slate-400 font-semibold">Contoh Kode (Belum Tersimpan):</div>
                        @foreach ($previewCodes as $c)
                            <div class="font-mono text-xs text-sky-300">{{ $c['username'] }} @if($c['password'] !== $c['username']) / {{ $c['password'] }} @endif</div>
                        @endforeach
                    </div>
                @endif
            </form>

            <div class="lg:col-span-7 noc-card p-5 space-y-3">
                <h3 class="text-sm font-bold">Riwayat Batch Voucher</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                            <tr>
                                <th class="text-left py-2">Batch</th>
                                <th class="text-left py-2">Paket</th>
                                <th class="text-right py-2">Qty / Sync</th>
                                <th class="text-right py-2">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                            @forelse ($batches as $b)
                                <tr>
                                    <td class="py-2.5">
                                        <div class="font-mono font-bold">{{ $b->batch_code }}</div>
                                        <div class="text-[11px] text-slate-400">{{ $b->name }}</div>
                                    </td>
                                    <td class="py-2.5">{{ $b->profile?->name }}</td>
                                    <td class="py-2.5 text-right font-mono">{{ $b->generated_count }}/{{ $b->quantity }} <span class="text-emerald-400">({{ $b->synced_count }} sync)</span></td>
                                    <td class="py-2.5 text-right space-x-1.5">
                                        <a href="{{ route('hotspot.batches.csv', $b) }}" class="text-sky-400 hover:underline font-semibold">CSV</a>
                                        <a href="{{ route('hotspot.vouchers.print', ['batch_id' => $b->id, 'format' => 'a4']) }}" target="_blank" class="text-indigo-400 hover:underline font-semibold">Cetak</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-slate-400">Belum ada batch voucher.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif ($tab === 'manual')
        <form wire:submit="createManualVoucher" class="max-w-2xl noc-card p-6 space-y-4 text-xs">
            <div>
                <h3 class="text-sm font-extrabold">Buat Kode Voucher Manual / Custom (Suka-Suka Admin)</h3>
                <p class="text-[11px] text-slate-500 mt-0.5">Ketik kode persis sesuai keinginan (misal <code>TAMU-BU-ANI</code> atau <code>KOST-12</code>), tarif kustom, tanggal tempo, kecepatan Mbps, dan jumlah perangkat.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-3.5">
                <div><label class="block font-semibold mb-1">Kode Voucher Exact</label><input type="text" wire:model="manualCode" placeholder="TAMU-BU-ANI" class="noc-input font-mono uppercase" required></div>
                <div><label class="block font-semibold mb-1">Password (Kosong = sama kode)</label><input type="text" wire:model="manualPassword" placeholder="Opsional" class="noc-input font-mono"></div>
                <div><label class="block font-semibold mb-1">Harga Kustom (Rp)</label><input type="number" wire:model="manualPriceIdr" class="noc-input font-mono" required></div>
                <div><label class="block font-semibold mb-1">Shared Users (Maks Perangkat)</label><input type="number" wire:model="manualSharedUsers" min="1" max="20" class="noc-input font-mono" required></div>
                <div><label class="block font-semibold mb-1">Download Limit (Mbps)</label><input type="number" step="0.5" wire:model="manualDownloadMbps" class="noc-input font-mono" required></div>
                <div><label class="block font-semibold mb-1">Upload Limit (Mbps)</label><input type="number" step="0.5" wire:model="manualUploadMbps" class="noc-input font-mono" required></div>
                <div><label class="block font-semibold mb-1">Tanggal Tempo Berakhir (Opsional)</label><input type="date" wire:model="manualExpiresAt" class="noc-input font-mono"></div>
                <div><label class="block font-semibold mb-1">Atau Durasi Masa Aktif (Jam)</label><input type="number" wire:model="manualValidityHours" placeholder="Contoh: 24" class="noc-input font-mono"></div>
                <div class="sm:col-span-2"><label class="block font-semibold mb-1">Catatan / Comment</label><input type="text" wire:model="manualComment" class="noc-input"></div>
                <div class="sm:col-span-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="manualSyncNow" class="rounded">
                        <span>Langsung buat & sinkronkan profil + user ke MikroTik Hotspot sekarang</span>
                    </label>
                </div>
            </div>
            <button type="submit" class="noc-btn-primary">Buat & Aktifkan Kode Manual &rarr;</button>
        </form>
    @else
        <div class="grid lg:grid-cols-12 gap-6 text-xs">
            <div class="lg:col-span-7 noc-card p-5 space-y-4">
                <h3 class="text-sm font-bold">Import CSV dari Mikhmon / Spreadsheet</h3>
                <p class="text-slate-400">Tempelkan data CSV (baris pertama sebagai header, contoh: <code>Username,Password,Profile,Comment</code>). Duplikat akan dilewati otomatis tanpa menghapus data router.</p>
                <textarea wire:model="csvText" rows="7" placeholder="Username,Password,Profile,Comment&#10;VC1001,VC1001,vc-1hari,import-lama" class="noc-input w-full font-mono"></textarea>
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                    <div><label class="block mb-1">Kolom User</label><input type="number" wire:model="colUsername" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">Kolom Pass</label><input type="number" wire:model="colPassword" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">Kolom Profile</label><input type="number" wire:model="colProfile" class="noc-input w-full font-mono"></div>
                    <div><label class="block mb-1">Kolom Comment</label><input type="number" wire:model="colComment" class="noc-input w-full font-mono"></div>
                    <div>
                        <label class="block mb-1">Fallback Paket</label>
                        <select wire:model="importFallbackProfileId" class="noc-input w-full">
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="previewImportCsv" class="px-4 py-2 rounded-xl bg-slate-200 dark:bg-white/10 font-bold cursor-pointer">Preview CSV</button>
                    <button type="button" wire:click="executeImportCsv" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">Jalankan Import</button>
                </div>

                @if ($csvPreview)
                    <div class="rounded-xl bg-slate-900/50 border border-white/10 p-3">
                        <div class="font-bold mb-1">Preview ({{ $csvPreview['total_rows'] }} baris data)</div>
                        <div class="font-mono text-[11px] text-slate-300">Headers: {{ implode(' | ', $csvPreview['headers']) }}</div>
                    </div>
                @endif
            </div>

            <div class="lg:col-span-5 noc-card p-5 space-y-3">
                <h3 class="text-sm font-bold">Riwayat Import</h3>
                @forelse ($imports as $imp)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/60 dark:border-white/[0.05] space-y-1">
                        <div class="font-bold">{{ $imp->filename }}</div>
                        <div class="font-mono text-[11px] text-slate-400">Total: {{ $imp->total_rows }} · Masuk: <span class="text-emerald-400">{{ $imp->imported_rows }}</span> · Duplikat: {{ $imp->duplicate_rows }} · Gagal: <span class="text-rose-400">{{ $imp->failed_rows }}</span></div>
                    </div>
                @empty
                    <div class="text-slate-400 py-6 text-center">Belum ada riwayat import.</div>
                @endforelse
            </div>
        </div>
    @endif
</div>
