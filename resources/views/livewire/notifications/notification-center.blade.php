<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Notification Center (Telegram & WhatsApp)</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Kelola template pesan otomatis untuk penjualan voucher, QRIS, reseller, dan alert router.</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-3 py-1.5 rounded-xl font-bold {{ $telegramReady ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400' }}">
                Telegram: {{ $telegramReady ? 'Configured' : 'Not Configured' }}
            </span>
            <span class="px-3 py-1.5 rounded-xl font-bold {{ $whatsappReady ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400' }}">
                WhatsApp API: {{ $whatsappReady ? 'Configured' : 'Not Configured' }}
            </span>
            <button type="button" wire:click="sendTest" class="px-3.5 py-1.5 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer">Test Telegram</button>
        </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 noc-card p-5 space-y-3">
            <h3 class="text-sm font-bold">Template Pesan (Editable)</h3>
            @foreach ($templates as $t)
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-slate-200/60 dark:border-white/[0.06] space-y-1.5">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="font-bold">{{ $t->name }}</span>
                            <span class="font-mono text-[10px] text-indigo-400 ml-1">{{ $t->event_key }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="uppercase text-[10px] px-2 py-0.5 rounded bg-white/10">{{ $t->channel }}</span>
                            <button type="button" wire:click="editTemplate({{ $t->id }})" class="text-sky-400 hover:underline font-semibold cursor-pointer">Edit</button>
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-400 font-mono">{{ $t->body_template }}</p>
                </div>
            @endforeach
        </div>

        <div class="lg:col-span-5 space-y-4">
            @if ($editingId)
                <form wire:submit="saveTemplate" class="noc-card p-5 space-y-3 border-indigo-500/40">
                    <h3 class="text-sm font-bold">Edit Template</h3>
                    <div>
                        <label class="block font-semibold mb-1">Channel</label>
                        <select wire:model="channel" class="noc-input w-full">
                            <option value="telegram">Telegram</option>
                            <option value="whatsapp">WhatsApp Official API</option>
                            <option value="both">Keduanya (Telegram & WhatsApp)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Isi Template</label>
                        <textarea wire:model="bodyTemplate" rows="4" class="noc-input w-full font-mono"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="isEnabled"> Aktifkan notifikasi ini</label>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('editingId', null)" class="px-3 py-1.5 rounded-lg bg-white/10 cursor-pointer">Batal</button>
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-indigo-600 text-white font-bold cursor-pointer">Simpan</button>
                    </div>
                </form>
            @endif

            <div class="noc-card p-5 space-y-2.5">
                <h3 class="text-sm font-bold">Log Pengiriman Terbaru</h3>
                @forelse ($logs as $log)
                    <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-white/[0.05] space-y-0.5">
                        <div class="flex justify-between">
                            <span class="font-bold uppercase">{{ $log->channel }} · {{ $log->event_key }}</span>
                            <span class="uppercase font-bold {{ $log->status === 'sent' ? 'text-emerald-400' : ($log->status === 'unconfigured' ? 'text-amber-400' : 'text-rose-400') }}">{{ $log->status }}</span>
                        </div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $log->body }}</div>
                    </div>
                @empty
                    <div class="py-6 text-center text-slate-400">Belum ada log notifikasi.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
