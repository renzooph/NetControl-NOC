<div class="space-y-5" wire:poll.30s>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Hotspot Active Users, Hosts & IP Binding</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Monitoring sesi aktif, kick user, bypass/block MAC langsung melalui backend MikroTik.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <select wire:model.live="routerId" class="noc-input text-xs py-1.5">
                @foreach ($routers as $r)
                    <option value="{{ $r->id }}">{{ $r->name }} ({{ strtoupper($r->driver) }})</option>
                @endforeach
            </select>
            @foreach (['active' => 'Active Users', 'hosts' => 'Hosts', 'bindings' => 'IP Bindings'] as $k => $lbl)
                <button type="button" wire:click="$set('tab', '{{ $k }}')" class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer {{ $tab === $k ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-white/10' }}">{{ $lbl }}</button>
            @endforeach
        </div>
    </div>

    @if ($tab === 'active')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="p-3 text-left">Username</th>
                        <th class="p-3 text-left">IP / MAC</th>
                        <th class="p-3 text-left">Uptime</th>
                        <th class="p-3 text-right">DL / UL</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($activeUsers as $u)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $u['user'] ?? '-' }}</td>
                            <td class="p-3 font-mono text-[11px]">{{ $u['address'] ?? '-' }}<div class="text-slate-400">{{ $u['mac_address'] ?? '-' }}</div></td>
                            <td class="p-3 font-mono">{{ $u['uptime'] ?? '0s' }}</td>
                            <td class="p-3 text-right font-mono">{{ \App\Support\Formatters::bytes((int) ($u['bytes_out'] ?? 0)) }} / {{ \App\Support\Formatters::bytes((int) ($u['bytes_in'] ?? 0)) }}</td>
                            <td class="p-3 text-right space-x-2">
                                <button type="button" wire:click="kickUser('{{ $u['id'] ?? '' }}', '{{ $u['user'] ?? '' }}')" class="text-rose-400 hover:underline font-bold cursor-pointer">Kick</button>
                                @if (! empty($u['mac_address']))
                                    <button type="button" wire:click="blockMac('{{ $u['mac_address'] }}')" class="text-amber-400 hover:underline font-semibold cursor-pointer">Block MAC</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-8 text-center text-slate-400">Tidak ada pengguna Hotspot yang aktif saat ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @elseif ($tab === 'hosts')
        <div class="noc-card overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                    <tr>
                        <th class="p-3 text-left">MAC Address</th>
                        <th class="p-3 text-left">IP Address</th>
                        <th class="p-3 text-left">Status</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                    @forelse ($hosts as $h)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $h['mac_address'] ?? '-' }}</td>
                            <td class="p-3 font-mono">{{ $h['address'] ?? '-' }}</td>
                            <td class="p-3">{{ ! empty($h['authorized']) ? 'Authorized' : (! empty($h['bypassed']) ? 'Bypassed' : 'Unauthorized') }}</td>
                            <td class="p-3 text-right">
                                <button type="button" wire:click="$set('bindMac', '{{ $h['mac_address'] ?? '' }}'); $set('tab', 'bindings')" class="text-indigo-400 hover:underline font-semibold cursor-pointer">Make Binding</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-8 text-center text-slate-400">Tidak ada host terdeteksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="grid lg:grid-cols-12 gap-5 text-xs">
            <form wire:submit="createBinding" class="lg:col-span-4 noc-card p-5 space-y-3">
                <h3 class="text-sm font-bold">Tambah IP Binding</h3>
                <div><label class="block mb-1">MAC Address</label><input type="text" wire:model="bindMac" placeholder="AA:BB:CC:DD:EE:FF" class="noc-input w-full font-mono" required></div>
                <div><label class="block mb-1">IP Address (Opsional)</label><input type="text" wire:model="bindIp" placeholder="192.168.88.50" class="noc-input w-full font-mono"></div>
                <div>
                    <label class="block mb-1">Tipe</label>
                    <select wire:model="bindType" class="noc-input w-full">
                        <option value="bypassed">Bypass (Tanpa Login)</option>
                        <option value="blocked">Blocked (Blokir MAC)</option>
                        <option value="regular">Regular</option>
                    </select>
                </div>
                <div><label class="block mb-1">Comment</label><input type="text" wire:model="bindComment" class="noc-input w-full"></div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">Simpan Binding</button>
            </form>

            <div class="lg:col-span-8 noc-card overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="text-slate-400 border-b border-slate-200/60 dark:border-white/[0.06]">
                        <tr>
                            <th class="p-3 text-left">MAC</th>
                            <th class="p-3 text-left">IP</th>
                            <th class="p-3 text-left">Type</th>
                            <th class="p-3 text-left">Comment</th>
                            <th class="p-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/40 dark:divide-white/[0.05]">
                        @forelse ($bindings as $b)
                            <tr>
                                <td class="p-3 font-mono font-bold">{{ $b['mac_address'] ?? '-' }}</td>
                                <td class="p-3 font-mono">{{ $b['address'] ?? '-' }}</td>
                                <td class="p-3 uppercase font-bold {{ ($b['type'] ?? '') === 'blocked' ? 'text-rose-400' : 'text-emerald-400' }}">{{ $b['type'] ?? '-' }}</td>
                                <td class="p-3 text-slate-400">{{ $b['comment'] ?? '-' }}</td>
                                <td class="p-3 text-right">
                                    <button type="button" wire:click="removeBinding('{{ $b['id'] ?? '' }}')" class="text-rose-400 hover:underline font-semibold cursor-pointer">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-slate-400">Belum ada IP binding.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
