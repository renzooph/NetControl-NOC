<x-layouts.public title="Internet Rumahan & Hotspot Lokal yang Stabil" :showMobileNav="true">
    {{-- Hero Section --}}
    <section class="bg-white border-b border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-16 sm:py-24">
            <div class="max-w-3xl space-y-6">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-sky-50 border border-sky-200/80 text-sky-700 text-xs font-semibold">
                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                    <span>Layanan Manajemen Jaringan Lokal & Hotspot Komunitas · trinet.web.id</span>
                </div>

                <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight text-[#0F172A] leading-[1.12]">
                    Internet Rumahan & Hotspot Lokal yang Stabil, Cepat, dan Transparan
                </h1>

                <p class="text-base sm:text-lg text-slate-600 leading-relaxed max-w-2xl">
                    Didukung backbone fiber <strong class="font-mono text-slate-900">300 Mbps</strong> dengan manajemen antrean pintar <strong class="text-slate-900">CAKE Anti-Lag QoS</strong> agar gaming, meeting WFH, dan streaming keluarga berjalan lancar tanpa saling berebut bandwidth.
                </p>

                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <a href="#paket-keluarga" class="px-6 py-3.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-sm font-semibold shadow-sm transition">
                        Lihat Paket Keluarga
                    </a>
                    <a href="{{ route('portal.voucher') }}" class="px-6 py-3.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold transition">
                        Beli Voucher Instan &rarr;
                    </a>
                </div>
            </div>

            {{-- Subtle Trust Strip --}}
            <div class="mt-14 pt-8 border-t border-slate-200/80 grid grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                <div class="flex items-center gap-3">
                    <div class="h-9 w-9 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center shrink-0"><i data-lucide="zap" class="w-4 h-4"></i></div>
                    <div><div class="font-bold text-slate-900">Jaringan Fiber Stabil</div><div class="text-slate-500">Backbone 300 Mbps terkelola</div></div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="h-9 w-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0"><i data-lucide="gauge" class="w-4 h-4"></i></div>
                    <div><div class="font-bold text-slate-900">Anti-Lag QoS</div><div class="text-slate-500">CAKE & FQ-CoDel bebas bufferbloat</div></div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="h-9 w-9 rounded-xl bg-slate-100 text-slate-800 flex items-center justify-center shrink-0"><i data-lucide="qr-code" class="w-4 h-4"></i></div>
                    <div><div class="font-bold text-slate-900">Pembayaran QRIS Otomatis</div><div class="text-slate-500">Kode aktif seketika setelah lunas</div></div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="h-9 w-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0"><i data-lucide="headset" class="w-4 h-4"></i></div>
                    <div><div class="font-bold text-slate-900">Dukungan Lokal Cepat</div><div class="text-slate-500">Teknisi siap bantu via WhatsApp</div></div>
                </div>
            </div>
        </div>
    </section>

    {{-- Monthly Family Packages Section --}}
    <section id="paket-keluarga" class="max-w-6xl mx-auto px-4 sm:px-6 py-16">
        <div class="flex flex-wrap items-end justify-between gap-4 mb-10">
            <div>
                <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">Paket Bulanan Keluarga</div>
                <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 mt-1">Satu Kode Keluarga, Seluruh Perangkat Nyaman</h2>
                <p class="text-sm text-slate-600 mt-2 max-w-xl">Kuota tanpa batas (Unlimited), tanggal jatuh tempo fleksibel per rumah, dan profil Anti-Lag QoS terpisah untuk setiap keluarga.</p>
            </div>
            <a href="{{ route('portal.member') }}" class="text-xs font-semibold text-sky-600 hover:text-sky-700">Sudah berlangganan? Buka Portal Member &rarr;</a>
        </div>

        <div class="grid md:grid-cols-3 gap-6">
            @foreach ($familyPackages as $pkg)
                <div class="rounded-2xl bg-white p-6 flex flex-col justify-between transition {{ $pkg->is_popular ? 'border-2 border-sky-600 shadow-lg shadow-sky-900/5 relative' : 'border border-slate-200 hover:border-slate-300' }}">
                    @if ($pkg->is_popular)
                        <span class="absolute -top-3 right-5 px-3 py-0.5 rounded-full bg-sky-600 text-white text-[11px] font-bold tracking-wide">POPULER</span>
                    @endif
                    <div class="space-y-4">
                        <div>
                            <h3 class="text-lg font-extrabold text-slate-900">{{ $pkg->name }}</h3>
                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">{{ $pkg->description }}</p>
                        </div>

                        <div class="py-4 border-y border-slate-100">
                            <div class="flex items-baseline gap-1">
                                <span class="font-mono text-3xl font-extrabold text-slate-900">{{ \App\Support\Formatters::rupiah($pkg->monthly_price_idr) }}</span>
                                <span class="text-xs text-slate-500">/ bulan</span>
                            </div>
                            <div class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 font-mono text-xs font-bold">
                                <i data-lucide="gauge" class="w-3.5 h-3.5"></i>
                                <span>{{ $pkg->speedLabel() }}</span>
                            </div>
                        </div>

                        <ul class="space-y-2.5 text-xs text-slate-600">
                            <li class="flex items-center gap-2"><i data-lucide="check" class="w-4 h-4 text-emerald-500 shrink-0"></i><span>Rekomendasi <strong>{{ $pkg->recommended_devices }}</strong> bersamaan</span></li>
                            <li class="flex items-center gap-2"><i data-lucide="check" class="w-4 h-4 text-emerald-500 shrink-0"></i><span>Unlimited Kuota (Tanpa FUP)</span></li>
                            <li class="flex items-center gap-2"><i data-lucide="check" class="w-4 h-4 text-emerald-500 shrink-0"></i><span><strong>Anti-Lag QoS</strong> (CAKE + FQ-CoDel)</span></li>
                            <li class="flex items-center gap-2"><i data-lucide="check" class="w-4 h-4 text-emerald-500 shrink-0"></i><span>Auto-login MAC Cookie & Portal Cek Tagihan</span></li>
                        </ul>
                    </div>

                    <div class="mt-6 pt-4">
                        <a href="https://wa.me/{{ $supportWa }}?text={{ urlencode('Halo Admin TRINET, saya tertarik mendaftar paket '.$pkg->name.' ('.$pkg->speedLabel().' - '.\App\Support\Formatters::rupiah($pkg->monthly_price_idr).'/bln).') }}"
                           target="_blank"
                           class="block w-full text-center py-3 rounded-xl text-xs font-bold transition {{ $pkg->is_popular ? 'bg-[#0F172A] hover:bg-slate-800 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-900' }}">
                            Daftar via WhatsApp &rarr;
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Quick Hotspot Voucher Preview --}}
    <section class="bg-white border-y border-slate-200/80 py-16">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="flex flex-wrap items-end justify-between gap-4 mb-8">
                <div>
                    <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">Voucher Hotspot Instan</div>
                    <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 mt-1">Butuh Akses Cepat Harian atau Mingguan?</h2>
                </div>
                <a href="{{ route('portal.voucher') }}" class="px-4 py-2 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-semibold">Lihat Semua Voucher &rarr;</a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach ($voucherPackages as $v)
                    <a href="{{ route('portal.voucher') }}" class="rounded-2xl border border-slate-200 bg-[#F8FAFC] hover:bg-white hover:border-sky-300 p-5 transition flex flex-col justify-between gap-4">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-slate-900">{{ $v->name }}</span>
                                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] font-mono text-slate-600">{{ \App\Support\Formatters::duration($v->validity_seconds ?? $v->uptime_limit_seconds) }}</span>
                            </div>
                            <div class="mt-2 text-xs font-mono text-sky-700 font-semibold">{{ $v->speedLabel() }}</div>
                        </div>
                        <div class="flex items-center justify-between pt-3 border-t border-slate-200/70">
                            <span class="font-mono text-lg font-extrabold text-slate-900">{{ \App\Support\Formatters::rupiah($v->price_idr) }}</span>
                            <span class="text-xs font-semibold text-sky-600">Beli &rarr;</span>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- How It Works (3 Simple Steps) --}}
    <section class="max-w-6xl mx-auto px-4 sm:px-6 py-16">
        <div class="text-center max-w-xl mx-auto mb-10">
            <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">Cara Kerja</div>
            <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 mt-1">Terkoneksi dalam 3 Langkah Sederhana</h2>
        </div>

        <div class="grid md:grid-cols-3 gap-6">
            @foreach ([
                ['num' => '01', 'title' => 'Pilih Paket', 'desc' => 'Pilih paket bulanan keluarga atau voucher hotspot sesuai kebutuhan kecepatan Mbps Anda.'],
                ['num' => '02', 'title' => 'Bayar QRIS / Transfer', 'desc' => 'Selesaikan pembayaran lewat QRIS otomatis, Virtual Account, atau konfirmasi langsung ke admin.'],
                ['num' => '03', 'title' => 'Aktif Otomatis', 'desc' => 'Kode voucher atau profil keluarga langsung aktif di router MikroTik TRINET tanpa menunggu lama.'],
            ] as $step)
                <div class="rounded-2xl border border-slate-200 bg-white p-6 space-y-2.5">
                    <span class="font-mono text-xs font-bold text-sky-600 bg-sky-50 px-2.5 py-1 rounded-lg">{{ $step['num'] }}</span>
                    <h3 class="text-base font-bold text-slate-900 pt-1">{{ $step['title'] }}</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">{{ $step['desc'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- FAQ Accordion --}}
    <section id="faq" class="max-w-4xl mx-auto px-4 sm:px-6 py-12">
        <div class="text-center mb-8">
            <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">Pertanyaan Umum</div>
            <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 mt-1">Bantuan & FAQ TRINET</h2>
        </div>

        <div class="space-y-3" x-data="{ open: 1 }">
            @foreach ([
                1 => ['q' => 'Bagaimana cara login setelah membeli voucher Wi-Fi TRINET?', 'a' => 'Hubungkan perangkat ke Wi-Fi TRINET-Hotspot, buka halaman login (login.trinet.web.id), masukkan kode voucher Anda, lalu klik Masuk Jaringan.'],
                2 => ['q' => 'Bagaimana kebijakan perangkat untuk Paket Bulanan Keluarga?', 'a' => 'Setiap keluarga mendapatkan 1 Kode Akses Keluarga (contoh: KEL-BUDI) yang dapat digunakan oleh beberapa perangkat (4 hingga 15 perangkat sesuai paket) dengan fitur MAC Cookie agar perangkat tidak perlu login berulang.'],
                3 => ['q' => 'Bagaimana cara melihat dan membayar tagihan bulanan keluarga?', 'a' => 'Buka halaman Portal Member (/member), masukkan Kode Keluarga atau nomor WhatsApp terdaftar untuk melihat tanggal tempo, jumlah perangkat aktif, dan tombol pembayaran.'],
                4 => ['q' => 'Apa yang terjadi jika telat membayar tagihan bulanan?', 'a' => 'TRINET menyediakan masa tenggang (default 3 hari). Setelah melewati masa tenggang, koneksi masuk mode Soft-Isolir (1 Mbps) agar Anda tetap bisa membuka Portal Member untuk melunasi tagihan dan otomatis aktif kembali.'],
            ] as $idx => $faq)
                <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                    <button type="button" @click="open = open === {{ $idx }} ? null : {{ $idx }}"
                            class="w-full px-5 py-4 text-left flex items-center justify-between gap-4 text-sm font-bold text-slate-900 cursor-pointer">
                        <span>{{ $faq['q'] }}</span>
                        <span class="text-slate-400 font-mono" x-text="open === {{ $idx }} ? '−' : '+'"></span>
                    </button>
                    <div x-show="open === {{ $idx }}" x-transition class="px-5 pb-4 text-xs text-slate-600 leading-relaxed border-t border-slate-100 pt-3">
                        {{ $faq['a'] }}
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</x-layouts.public>
