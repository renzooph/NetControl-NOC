<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">QRIS Self-Service Orders & Webhook Audit</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Pantau pembayaran QRIS masuk, retry fulfillment ke MikroTik, dan audit log webhook.</p>
        </div>
        <div class="flex gap-2 text-xs">
            <button type="button" wire:click="$set('tab', 'orders')" class="px-3.5 py-2 rounded-xl font-bold cursor-pointer {{ $tab === 'orders' ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-white/10' }}">QRIS Orders</button>
            <button type="button" wire:click="$set('tab', 'webhooks')" class="px-3.5 py-2 rounded-xl font-bold cursor-pointer {{ $tab === 'webhooks' ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-white/10' }}">Webhook Events</button>
        </div>
    </div>

    @if ($tab === 'orders')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="p-3 text-left">Order ID</th>
                        <th class="p-3 text-left">Paket / WA</th>
                        <th class="p-3 text-left">Gateway</th>
                        <th class="p-3 text-right">Nominal</th>
                        <th class="p-3 text-left">Payment / Fulfillment</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($orders as $o)
                        <tr>
                            <td class="p-3">
                                <div class="font-mono font-bold">{{ $o->order_code }}</div>
                                <div class="text-[10px] text-slate-400">{{ \App\Support\Formatters::jakartaTime($o->created_at) }}</div>
                            </td>
                            <td class="p-3">
                                <div class="font-semibold">{{ $o->profile?->name }} × {{ $o->quantity }}</div>
                                <div class="font-mono text-[11px] text-slate-400">{{ $o->customer_whatsapp ?? '-' }}</div>
                            </td>
                            <td class="p-3">{{ $o->gateway?->display_name ?? '-' }} @if($o->is_simulated)<span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-400 text-[10px] font-bold">SBX</span>@endif</td>
                            <td class="p-3 text-right font-mono font-bold">{{ \App\Support\Formatters::rupiah($o->amount_idr) }}</td>
                            <td class="p-3 space-x-1">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $o->payment_status === 'paid' ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400' }}">{{ $o->payment_status }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $o->fulfillment_status === 'fulfilled' ? 'bg-sky-500/15 text-sky-400' : ($o->fulfillment_status === 'failed' ? 'bg-rose-500/15 text-rose-400' : 'bg-slate-500/20 text-slate-400') }}">{{ $o->fulfillment_status }}</span>
                                @if ($o->fulfillment_error)
                                    <div class="text-[10px] text-rose-400 mt-0.5">{{ $o->fulfillment_error }}</div>
                                @endif
                            </td>
                            <td class="p-3 text-right space-x-2">
                                @if ($o->payment_status === 'pending' && $o->gateway?->provider === 'manual_qris')
                                    <button type="button" wire:click="confirmManual({{ $o->id }})" class="text-emerald-400 hover:underline font-bold cursor-pointer">Konfirmasi Bayar</button>
                                @endif
                                @if ($o->payment_status === 'paid' && $o->fulfillment_status !== 'fulfilled')
                                    <button type="button" wire:click="retryFulfillment({{ $o->id }})" class="text-amber-400 hover:underline font-bold cursor-pointer">Retry Fulfillment</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada pesanan QRIS.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $orders->links() }}</div>
    @else
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="p-3 text-left">Waktu</th>
                        <th class="p-3 text-left">Provider / Event Key</th>
                        <th class="p-3 text-left">Order</th>
                        <th class="p-3 text-left">Signature / Status</th>
                        <th class="p-3 text-left">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($webhooks as $w)
                        <tr>
                            <td class="p-3 font-mono text-[11px]">{{ \App\Support\Formatters::jakartaTime($w->received_at) }}</td>
                            <td class="p-3"><strong class="uppercase">{{ $w->provider }}</strong><div class="font-mono text-[10px] text-slate-400">{{ $w->event_key }}</div></td>
                            <td class="p-3 font-mono">{{ $w->order_code ?? '-' }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $w->signature_valid ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400' }}">{{ $w->signature_valid ? 'SIG OK' : 'INVALID SIG' }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-white/10">{{ $w->status }}</span>
                            </td>
                            <td class="p-3 text-slate-400">{{ $w->error_message ?? 'OK' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-8 text-center text-slate-400">Belum ada webhook masuk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
