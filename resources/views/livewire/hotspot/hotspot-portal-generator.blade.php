<div class="space-y-6">
    <div>
        <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">MikroTik Captive Portal Generator</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Buat paket template HTML Hotspot RouterOS (CHAP/PAP MD5, login, status, logout, error, redirect) dengan tombol Beli Voucher QRIS.</p>
    </div>

    <div class="grid lg:grid-cols-12 gap-6 text-xs">
        <div class="lg:col-span-5 noc-card p-5 space-y-3.5">
            <h3 class="text-sm font-bold">Kustomisasi Portal</h3>
            <div>
                <label class="block font-semibold mb-1">Tema Tampilan</label>
                <select wire:model.live="theme" class="noc-input w-full">
                    @foreach ($themes as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div><label class="block font-semibold mb-1">Nama Jaringan Wi-Fi</label><input type="text" wire:model.live="networkName" class="noc-input w-full"></div>
            <div><label class="block font-semibold mb-1">SSID</label><input type="text" wire:model.live="ssid" class="noc-input w-full font-mono"></div>
            <div><label class="block font-semibold mb-1">URL Portal Beli Voucher (/buy)</label><input type="url" wire:model.live="buyUrl" class="noc-input w-full font-mono"></div>
            <div><label class="block font-semibold mb-1">Kontak Bantuan</label><input type="text" wire:model.live="contactInfo" class="noc-input w-full"></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block font-semibold mb-1">URL Logo (Opsional)</label><input type="url" wire:model.live="logoUrl" class="noc-input w-full"></div>
                <div><label class="block font-semibold mb-1">Warna Aksen</label><input type="color" wire:model.live="accentColor" class="h-9 w-20 rounded-lg bg-transparent border border-white/10"></div>
            </div>

            <a href="{{ $downloadUrl }}" class="block w-full text-center py-2.5 rounded-xl bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 text-white font-bold shadow">
                Download ZIP Template Hotspot ({{ count($fileList) }} File)
            </a>
        </div>

        <div class="lg:col-span-7 space-y-4">
            <div class="noc-card p-5 space-y-3">
                <h3 class="text-sm font-bold">File yang Dihasilkan dalam ZIP</h3>
                <div class="flex flex-wrap gap-2">
                    @foreach ($fileList as $file)
                        <span class="px-2.5 py-1 rounded-lg bg-indigo-500/15 text-indigo-400 font-mono text-[11px]">{{ $file }}</span>
                    @endforeach
                </div>
                <div class="rounded-xl bg-slate-900/70 border border-white/10 p-4 space-y-2 text-[11px] text-slate-300 leading-relaxed">
                    <div class="font-bold text-white">Panduan Upload ke MikroTik RB750Gr3:</div>
                    <ol class="list-decimal list-inside space-y-1">
                        <li>Ekstrak ZIP, lalu upload semua file ke folder <code>/hotspot</code> atau <code>/flash/hotspot</code> via WinBox Files / SFTP.</li>
                        <li>Pastikan profil Hotspot menggunakan <code>login-by=http-chap,http-pap,mac-cookie</code> agar password login di-hash dengan MD5 CHAP.</li>
                        <li>Buka menu <strong>Pengaturan Hotspot → Walled Garden</strong> lalu klik <strong>Auto Configure Walled Garden</strong> agar pelanggan bisa membuka halaman <code>/buy</code> sebelum login.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
