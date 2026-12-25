<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Home & VPS Management Topology</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Double-NAT Phase 1 home architecture managed securely via outbound WireGuard tunnel from MikroTik to VPS.</p>
        </div>
        <x-noc.status-badge :status="$router?->isMockMode() ? 'simulated' : ($router?->status ?? 'offline')" :label="$router?->isMockMode() ? 'SIMULATION TOPOLOGY' : 'LIVE TOPOLOGY'" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        {{-- Physical Home Network Path --}}
        <div class="noc-card p-6 xl:col-span-2">
            <div class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-5">Home Data Plane (Double NAT Stage 1)</div>

            <div class="flex flex-col items-center space-y-3">
                {{-- ISP --}}
                <div class="w-full max-w-md rounded-lg border border-sky-500/30 bg-sky-500/5 p-3.5 text-center">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">INTERNET · Fiber ISP 300 Mbps</div>
                    <div class="text-[11px] font-mono text-slate-500">Download: 300 Mbps · Upload: Pending Physical Measurement</div>
                </div>

                <div class="h-5 w-0.5 bg-slate-300 dark:bg-slate-700"></div>

                {{-- Huawei ONT --}}
                <div class="w-full max-w-md rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 p-3.5">
                    <div class="flex items-center justify-between">
                        <div class="text-xs font-bold text-slate-900 dark:text-white">Huawei HG8145V5 (ONT · Router Mode)</div>
                        <x-noc.status-badge :status="$ont?->status ?? 'unknown'" />
                    </div>
                    <div class="text-[11px] font-mono text-slate-500 mt-1">
                        IP: {{ $ont?->ip_address ?? '192.168.100.1' }} · Monitoring: LIMITED (ICMP only) · NAT #1
                    </div>
                </div>

                <div class="h-5 w-0.5 bg-slate-300 dark:bg-slate-700"></div>

                {{-- MikroTik Main Router --}}
                <div class="w-full max-w-lg rounded-lg border-2 border-sky-500/60 bg-white dark:bg-slate-900 p-4 shadow-xs">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $router?->model ?? 'MikroTik hEX Refresh E50UG' }}</div>
                            <div class="text-[11px] font-mono text-slate-500">Primary Gateway · WAN: {{ $router?->wan_interface }} · LAN: {{ $router?->lan_ip }}/24 · VPN: {{ $router?->vpn_ip }}</div>
                        </div>
                        <x-noc.status-badge :status="$router?->status ?? 'not_connected'" />
                    </div>
                    <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-500 flex flex-wrap justify-between gap-2">
                        <span>NAT #2 · DHCP Server · Per-User Bandwidth Queues</span>
                        <span class="font-mono">REST API: VPN Only (No WAN Exposure)</span>
                    </div>
                </div>

                <div class="h-5 w-0.5 bg-slate-300 dark:bg-slate-700"></div>

                {{-- Downstream LAN Branch --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 w-full max-w-2xl">
                    <div class="rounded-lg border border-slate-200 dark:border-slate-800 p-3.5 bg-slate-50/70 dark:bg-slate-900/60">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-900 dark:text-white">Totolink AC1200 (AP)</span>
                            <x-noc.status-badge :status="$ap?->status ?? 'unknown'" />
                        </div>
                        <div class="text-[11px] font-mono text-slate-500 mt-1">IP: {{ $ap?->ip_address ?? '192.168.88.2' }} · Limited (ICMP)</div>
                        <div class="mt-2 text-xs text-slate-700 dark:text-slate-300">WiFi Clients: <strong class="font-mono">{{ $wifiOnline }} / {{ $wifiTotal }}</strong> online</div>
                    </div>

                    <div class="rounded-lg border border-slate-200 dark:border-slate-800 p-3.5 bg-slate-50/70 dark:bg-slate-900/60">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-900 dark:text-white">Gigabit Ethernet Switch</span>
                            <x-noc.status-badge status="unsupported" label="UNSUPPORTED" />
                        </div>
                        <div class="text-[11px] font-mono text-slate-500 mt-1">Unmanaged L2 · No SNMP / API</div>
                        <div class="mt-2 text-xs text-slate-700 dark:text-slate-300">Wired Clients: <strong class="font-mono">{{ $wiredOnline }} / {{ $wiredTotal }}</strong> online</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- WireGuard Control Plane --}}
        <div class="noc-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div class="text-xs font-bold uppercase tracking-wider text-slate-500">WireGuard Management Plane</div>
                <x-noc.status-badge :status="$vpn['status']" />
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                MikroTik initiates an outbound WireGuard tunnel with <code class="font-mono">PersistentKeepalive=25</code> so management works seamlessly behind double NAT / CGNAT without exposing router ports to the public internet.
            </p>
            <div class="space-y-2.5">
                @foreach ($vpn['peers'] as $peer)
                    <div class="p-3 rounded-md border border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-900 dark:text-white">{{ $peer->name }}</span>
                            <x-noc.status-badge :status="$peer->status" />
                        </div>
                        <div class="text-[11px] font-mono text-sky-600 dark:text-sky-400 mt-0.5">{{ $peer->vpn_ip }}</div>
                        <div class="text-[10px] font-mono text-slate-400 mt-0.5">Allowed: {{ $peer->allowed_ips }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
