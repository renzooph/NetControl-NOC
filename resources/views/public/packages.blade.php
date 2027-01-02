<x-layouts.public title="Paket Bulanan & Voucher" :showMobileNav="true">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12 space-y-12">
        <div class="max-w-2xl">
            <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">Transparan & Tanpa Biaya Tersembunyi</div>
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 mt-1">Paket Bulanan & Voucher TRINET</h1>
            <p class="text-sm text-slate-600 mt-2">Semua kecepatan ditampilkan secara jujur dalam satuan Mbps dengan pembagian koneksi rata dan anti-lag.</p>
        </div>

        <div class="grid md:grid-cols-3 gap-6">
            @foreach ($familyPackages as $pkg)
                <div class="rounded-2xl bg-white p-6 flex flex-col justify-between {{ $pkg->is_popular ? 'border-2 border-sky-600 shadow-lg' : 'border border-slate-200' }}">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <h2 class="text-lg font-extrabold text-slate-900">{{ $pkg->name }}</h2>
                            @if ($pkg->is_popular)<span class="px-2.5 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-bold">POPULER</span>@endif
                        </div>
                        <p class="text-xs text-slate-500">{{ $pkg->description }}</p>
                        <div class="font-mono text-3xl font-extrabold text-slate-900">{{ \App\Support\Formatters::rupiah($pkg->monthly_price_idr) }}<span class="text-xs font-sans font-normal text-slate-500">/bln</span></div>
                        <div class="text-xs font-mono text-sky-700 font-bold">{{ $pkg->speedLabel() }} · Upload {{ \App\Support\Formatters::mbpsNumber($pkg->upload_mbps) }} Mbps</div>
                        <div class="text-xs text-slate-600">Nyaman untuk {{ trim(str_ireplace('perangkat', '', $pkg->recommended_devices)) }} perangkat sekaligus</div>
                    </div>
                    <a href="https://wa.me/{{ $supportWa }}?text={{ urlencode('Halo TRINET, saya mau daftar paket '.$pkg->name) }}" target="_blank"
                       class="mt-6 block w-full text-center py-3 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold">
                        Hubungi Admin & Daftar
                    </a>
                </div>
            @endforeach
        </div>

        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-extrabold text-slate-900">Paket Voucher Hotspot</h2>
                <a href="{{ route('portal.voucher') }}" class="text-xs font-bold text-sky-600 hover:underline">Beli via QRIS &rarr;</a>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach ($voucherPackages as $v)
                    <a href="{{ route('portal.voucher') }}" class="rounded-2xl border border-slate-200 bg-white hover:border-sky-300 p-4 space-y-2 transition">
                        <div class="font-bold text-sm text-slate-900">{{ $v->name }}</div>
                        <div class="text-xs font-mono text-sky-700">{{ $v->speedLabel() }} · {{ \App\Support\Formatters::duration($v->validity_seconds ?? $v->uptime_limit_seconds) }}</div>
                        <div class="font-mono text-lg font-extrabold text-slate-900 pt-1">{{ \App\Support\Formatters::rupiah($v->price_idr) }}</div>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</x-layouts.public>
