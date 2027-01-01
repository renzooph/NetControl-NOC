<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">TRINET Telegram Bot Center</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Kelola Bot Telegram Pembeli Voucher QRIS, Portal Member Keluarga PPPoE/Hotspot, dan Admin NOC Command Center.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-3 py-1.5 rounded-xl font-bold {{ $hasBotToken ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400' : 'bg-amber-500/12 text-amber-700 dark:text-amber-400' }}">
                Token: {{ $hasBotToken ? 'Terkonfigurasi (Encrypted)' : 'Belum Diisi' }}
            </span>
            @if ($botUsername)
                <span class="px-3 py-1.5 rounded-xl bg-sky-500/12 text-sky-700 dark:text-sky-400 font-mono font-bold">{{ '@' . $botUsername }}</span>
            @endif
        </div>
    </div>

    {{-- Tabs --}}
    <div class="noc-tabs">
        <button type="button" wire:click="$set('tab', 'config')" class="noc-tab {{ $tab === 'config' ? 'noc-tab-active' : 'noc-tab-inactive' }}">Konfigurasi & Webhook</button>
        <button type="button" wire:click="$set('tab', 'users')" class="noc-tab {{ $tab === 'users' ? 'noc-tab-active' : 'noc-tab-inactive' }}">User Tertaut ({{ $users->count() }})</button>
        <button type="button" wire:click="$set('tab', 'logs')" class="noc-tab {{ $tab === 'logs' ? 'noc-tab-active' : 'noc-tab-inactive' }}">Log Webhook & Pesan</button>
    </div>

    @if ($tab === 'config')
        <div class="grid lg:grid-cols-12 gap-6">
            {{-- Settings Form --}}
            <form wire:submit="saveSettings" class="lg:col-span-7 noc-card p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Kredensial & Fitur Bot</h3>

                <div>
                    <label class="block font-semibold mb-1">Telegram Bot Token (Terenkripsi)</label>
                    <input type="password" wire:model="botToken" placeholder="{{ $hasBotToken ? '•••••••• (kosongkan untuk mempertahankan token lama)' : 'Tempel token dari @BotFather' }}" class="noc-input font-mono">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Webhook Secret Token (<code>X-Telegram-Bot-Api-Secret-Token</code>)</label>
                    <input type="password" wire:model="webhookSecret" placeholder="{{ $hasSecret ? '•••••••• (kosongkan untuk mempertahankan secret lama)' : 'Kosongkan untuk auto-generate' }}" class="noc-input font-mono">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Admin Telegram Chat IDs (pisahkan koma)</label>
                    <input type="text" wire:model="adminChatIds" placeholder="Contoh: 123456789, 987654321" class="noc-input font-mono">
                    <p class="text-[11px] text-slate-500 mt-1">Hanya Chat ID ini (atau yang di-pair via <code>/pair</code>) yang diizinkan mengakses <code>/admin</code> dan konfirmasi QRIS.</p>
                </div>

                <div class="grid sm:grid-cols-2 gap-2.5 pt-2">
                    <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/70 dark:border-white/[0.06] cursor-pointer">
                        <input type="checkbox" wire:model="botEnabled" class="rounded"> <span>Aktifkan Bot Telegram</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/70 dark:border-white/[0.06] cursor-pointer">
                        <input type="checkbox" wire:model="voucherEnabled" class="rounded"> <span>Beli Voucher via Bot</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/70 dark:border-white/[0.06] cursor-pointer">
                        <input type="checkbox" wire:model="memberEnabled" class="rounded"> <span>Portal Member Keluarga</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/70 dark:border-white/[0.06] cursor-pointer">
                        <input type="checkbox" wire:model="adminAlertsEnabled" class="rounded"> <span>Notifikasi Admin Real-Time</span>
                    </label>
                    <label class="sm:col-span-2 flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/70 dark:border-white/[0.06] cursor-pointer">
                        <input type="checkbox" wire:model="memberRemindersEnabled" class="rounded"> <span>Pengingat Jatuh Tempo Otomatis ke Telegram Member</span>
                    </label>
                </div>

                <div class="flex flex-wrap gap-2 pt-2">
                    <button type="submit" class="noc-btn-primary">Simpan Pengaturan</button>
                    <button type="button" wire:click="setupWebhook" class="noc-btn-secondary">Set Webhook & Sync Menu Commands</button>
                </div>
            </form>

            {{-- Right: Webhook Status & One-Time Admin Pairing --}}
            <div class="lg:col-span-5 space-y-5">
                <div class="noc-card p-5 space-y-3.5">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Pairing Admin Sekali Pakai</h3>
                    <p class="text-[11px] text-slate-500">Tidak perlu cari Chat ID manual. Klik tombol di bawah, lalu kirim perintah <code>/pair KODE</code> langsung ke bot Telegram Anda.</p>
                    <button type="button" wire:click="generatePairingCode" class="noc-btn-primary w-full">Generate Kode Pairing Admin</button>

                    @if ($generatedPairingCode)
                        <div class="rounded-xl bg-sky-50 dark:bg-sky-500/10 border border-sky-200 dark:border-sky-500/30 p-3.5 space-y-1">
                            <div class="text-[11px] text-sky-700 dark:text-sky-300 font-semibold">Kirim pesan ini ke Bot (berlaku 10 menit):</div>
                            <div class="font-mono text-base font-extrabold text-slate-900 dark:text-white select-all">/pair {{ $generatedPairingCode }}</div>
                        </div>
                    @endif
                </div>

                <div class="noc-card p-5 space-y-3.5">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Webhook & Diagnostik</h3>
                    <div class="p-2.5 rounded-xl bg-slate-100 dark:bg-white/[0.04] font-mono text-[11px] break-all">
                        Endpoint: {{ $webhookUrl }}
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="checkWebhookStatus" class="noc-btn-secondary flex-1">Cek Status Webhook</button>
                        <button type="button" wire:click="sendTestToAdmins" class="noc-btn-secondary flex-1">Kirim Pesan Tes ke Admin</button>
                    </div>

                    @if ($webhookInfo)
                        <div class="rounded-xl bg-slate-900 text-sky-100 p-3.5 font-mono text-[11px] space-y-1 overflow-x-auto">
                            <div>URL: {{ $webhookInfo['url'] ?? '(belum diset)' }}</div>
                            <div>Pending Updates: {{ $webhookInfo['pending_update_count'] ?? 0 }}</div>
                            <div>Last Error: {{ $webhookInfo['last_error_message'] ?? ($webhookInfo['error'] ?? 'Tidak ada') }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @elseif ($tab === 'users')
        <div class="noc-card overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr>
                        <th class="noc-table-th">Nama & Username</th>
                        <th class="noc-table-th">Chat ID</th>
                        <th class="noc-table-th">Role</th>
                        <th class="noc-table-th">Akun Keluarga Tertaut</th>
                        <th class="noc-table-th">Interaksi Terakhir</th>
                        <th class="noc-table-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $u)
                        <tr>
                            <td class="noc-table-td">
                                <div class="font-bold">{{ $u->full_name ?: 'Tanpa Nama' }}</div>
                                <div class="font-mono text-[11px] text-slate-400">{{ $u->telegram_username ? '@' . $u->telegram_username : '-' }}</div>
                            </td>
                            <td class="noc-table-td font-mono">{{ $u->telegram_chat_id }}</td>
                            <td class="noc-table-td">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $u->role === 'admin' ? 'bg-sky-500/15 text-sky-600' : 'bg-slate-200/80 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">{{ $u->role }}</span>
                            </td>
                            <td class="noc-table-td">
                                @if ($u->familyMember)
                                    <div class="font-semibold">{{ $u->familyMember->family_name }}</div>
                                    <div class="font-mono text-[11px] text-sky-600">{{ $u->familyMember->access_code }}</div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="noc-table-td font-mono text-[11px]">{{ \App\Support\Formatters::jakartaTime($u->last_interaction_at, 'd/m H:i') }}</td>
                            <td class="noc-table-td text-right space-x-2">
                                <button type="button" wire:click="toggleUserRole({{ $u->id }})" class="text-sky-600 hover:underline font-semibold cursor-pointer">{{ $u->role === 'admin' ? 'Jadikan Customer' : 'Jadikan Admin' }}</button>
                                @if ($u->family_member_id)
                                    <button type="button" wire:click="unlinkUser({{ $u->id }})" class="text-rose-600 hover:underline font-semibold cursor-pointer">Lepas Tautan</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada user Telegram yang berinteraksi dengan bot.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="noc-card overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr>
                        <th class="noc-table-th">Waktu</th>
                        <th class="noc-table-th">Arah</th>
                        <th class="noc-table-th">Chat ID</th>
                        <th class="noc-table-th">Event / Command</th>
                        <th class="noc-table-th">Status</th>
                        <th class="noc-table-th">Detail Error</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $l)
                        <tr>
                            <td class="noc-table-td font-mono text-[11px]">{{ \App\Support\Formatters::jakartaTime($l->created_at, 'd/m H:i:s') }}</td>
                            <td class="noc-table-td uppercase font-bold text-[10px] {{ $l->direction === 'inbound' ? 'text-sky-600' : 'text-violet-600' }}">{{ $l->direction }}</td>
                            <td class="noc-table-td font-mono">{{ $l->telegram_chat_id ?: '-' }}</td>
                            <td class="noc-table-td font-mono">{{ $l->event_type }} · {{ $l->command_or_action }}</td>
                            <td class="noc-table-td">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $l->status === 'ok' ? 'bg-emerald-500/15 text-emerald-600' : 'bg-rose-500/15 text-rose-600' }}">{{ $l->status }}</span>
                            </td>
                            <td class="noc-table-td text-rose-500">{{ $l->error_message ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada log aktivitas Telegram Bot.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
