<div class="max-w-3xl mx-auto px-4 sm:px-6 py-10 space-y-6">
    @if (! $member)
        <div class="max-w-md mx-auto rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 shadow-xs space-y-5">
            <div class="space-y-1">
                <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">TRINET Member App</div>
                <h1 class="text-2xl font-extrabold text-slate-900">Portal Member Keluarga</h1>
                <p class="text-xs text-slate-500">Masuk dengan Kode Keluarga (misal <code class="font-mono text-slate-800">KEL-BUDI</code>) atau Nomor WhatsApp terdaftar untuk cek koneksi dan tagihan bulanan.</p>
            </div>

            @if ($errorMessage)
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700 font-medium">{{ $errorMessage }}</div>
            @endif

            <form wire:submit="signIn" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kode Keluarga / Nomor WhatsApp</label>
                    <input type="text" wire:model="identifier" placeholder="Contoh: KEL-BUDI atau 0812..." required
                           class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-sm font-mono text-slate-900 focus:border-sky-500 focus:bg-white outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">PIN (Kosongkan jika tidak diatur)</label>
                    <input type="password" wire:model="pin" placeholder="Opsional"
                           class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-mono text-slate-900 focus:border-sky-500 focus:bg-white outline-none">
                </div>
                <button type="submit" class="w-full py-3 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
                    Masuk Portal Member &rarr;
                </button>
            </form>
        </div>
    @else
        @php
            $statusStyles = [
                'active' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'Aktif · Normal'],
                'due_soon' => ['bg-sky-50 text-sky-700 border-sky-200', 'Mendekati Jatuh Tempo'],
                'grace_period' => ['bg-amber-50 text-amber-700 border-amber-200', 'Masa Tenggang'],
                'isolated' => ['bg-rose-50 text-rose-700 border-rose-200', 'Soft-Isolir (1 Mbps)'],
                'suspended' => ['bg-rose-50 text-rose-700 border-rose-200', 'Dinonaktifkan'],
            ];
            [$stClass, $stLabel] = $statusStyles[$member->status] ?? ['bg-slate-100 text-slate-700 border-slate-200', strtoupper($member->status)];
            $daysLeft = $member->daysUntilDue();
            $openInvoice = $member->invoices->whereIn('status', ['unpaid', 'overdue'])->first();
        @endphp

        {{-- Top Member Header --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-extrabold text-slate-900">{{ $member->family_name }}</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $stClass }}">{{ $stLabel }}</span>
                </div>
                <div class="text-xs text-slate-500 mt-1">
                    Kode Akses: <strong class="font-mono text-slate-900">{{ $member->access_code }}</strong> · {{ $member->address_note ?: 'Member TRINET' }}
                </div>
            </div>
            <button type="button" wire:click="signOut" class="px-3.5 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-semibold text-slate-600 cursor-pointer">
                Keluar
            </button>
        </div>

        {{-- 4 Key Metrics Grid --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                <div class="text-[11px] font-semibold text-slate-500">Paket & Kecepatan</div>
                <div class="font-mono text-lg font-extrabold text-sky-600 mt-1">{{ \App\Support\Formatters::mbpsNumber($member->effectiveDownloadMbps()) }} Mbps</div>
                <div class="text-[11px] text-slate-500 mt-0.5 truncate">{{ $member->package?->name ?? 'Custom Plan' }}</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                @if ($member->connection_mode === 'pppoe')
                    <div class="text-[11px] font-semibold text-slate-500">Status Router PPPoE</div>
                    <div class="font-mono text-lg font-extrabold {{ ($pppSession['online'] ?? false) ? 'text-emerald-600' : 'text-rose-600' }} mt-1">
                        {{ ($pppSession['online'] ?? false) ? 'Online' : 'Offline' }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5 truncate">
                        @if ($pppSession['online'] ?? false)
                            IP {{ $pppSession['address'] ?? '-' }} · Uptime {{ $pppSession['uptime'] ?? '-' }}
                        @else
                            Router rumah tidak terhubung
                        @endif
                    </div>
                @else
                    <div class="text-[11px] font-semibold text-slate-500">Perangkat Aktif</div>
                    <div class="font-mono text-lg font-extrabold text-slate-900 mt-1">{{ $activeDevices }} / {{ $member->max_devices }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $member->mac_cookie_enabled ? 'MAC Cookie Aktif' : 'Login Manual' }}</div>
                @endif
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                <div class="text-[11px] font-semibold text-slate-500">Tagihan Bulanan</div>
                <div class="font-mono text-lg font-extrabold text-slate-900 mt-1">{{ \App\Support\Formatters::rupiah($member->monthly_price_idr) }}</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Tempo tgl {{ $member->billing_day }} setiap bulan</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                <div class="text-[11px] font-semibold text-slate-500">Jatuh Tempo Berikutnya</div>
                <div class="font-mono text-base font-extrabold {{ $daysLeft < 0 ? 'text-rose-600' : ($daysLeft <= 3 ? 'text-amber-600' : 'text-emerald-600') }} mt-1">
                    {{ $member->next_due_date?->format('d M Y') ?? '-' }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">
                    {{ $daysLeft >= 0 ? "Sisa {$daysLeft} hari lagi" : 'Terlambat '.abs($daysLeft).' hari' }}
                </div>
            </div>
        </div>

        {{-- Active Unpaid Invoice Action Banner --}}
        @if ($openInvoice)
            <div class="rounded-2xl border-2 border-sky-200 bg-sky-50/50 p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="text-xs font-mono font-bold text-sky-700">{{ $openInvoice->invoice_number }} · Periode {{ $openInvoice->billing_period }}</div>
                    <div class="text-lg font-extrabold font-mono text-slate-900 mt-0.5">{{ \App\Support\Formatters::rupiah($openInvoice->amount_idr) }}</div>
                    <div class="text-xs text-slate-600">Jatuh tempo {{ $openInvoice->due_date?->format('d M Y') }}</div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="payInvoice({{ $openInvoice->id }})" class="px-5 py-2.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
                        Bayar Tagihan &rarr;
                    </button>
                    @if (($defaultGatewayProvider ?? '') !== 'meldapay')
                        <a href="https://wa.me/{{ $supportWa }}?text={{ urlencode('Halo Admin TRINET, saya ingin konfirmasi pembayaran tagihan '.$openInvoice->invoice_number.' atas nama '.$member->family_name.' sebesar '.\App\Support\Formatters::rupiah($openInvoice->amount_idr)) }}"
                           target="_blank"
                           class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                            Konfirmasi via WA
                        </a>
                    @endif
                </div>
            </div>
        @endif
        @if (! $openInvoice)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="text-sm font-bold text-slate-900">Ingin Bayar Tagihan Lebih Awal?</div>
                    <p class="text-xs text-slate-500 mt-0.5">Langsung tampilkan QRIS Dinamis untuk jatuh tempo {{ $member->next_due_date?->format('d M Y') ?? 'berikutnya' }} ({{ \App\Support\Formatters::rupiah($member->monthly_price_idr) }}).</p>
                </div>
                <button type="button" wire:click="payEarlyNow" class="px-5 py-2.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold cursor-pointer">
                    Bayar via QRIS Sekarang &rarr;
                </button>
            </div>
        @endif

        @if ($paymentResult)
            @php
                $payProvider = (string) ($paymentResult['provider'] ?? '');
                $payStatus = (string) ($paymentResult['status'] ?? '');
                $isMeldaPay = $payProvider === 'meldapay';
                $isManualQris = $payProvider === 'manual_qris';
                $baseAmt = (int) ($paymentResult['amount_idr'] ?? $member->monthly_price_idr);
                $totalPayable = (int) ($paymentResult['total_paid_idr'] ?? $baseAmt);
                $buyerFee = max(0, $totalPayable - $baseAmt);
                $payExpiresAt = ! empty($paymentResult['expires_at']) ? \Carbon\Carbon::parse($paymentResult['expires_at']) : null;
                $remainingSec = $payExpiresAt ? max(0, $payExpiresAt->timestamp - now()->timestamp) : 0;
            @endphp
            <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4 text-xs"
                 @if ($payStatus === 'pending' && $isMeldaPay)
                     wire:poll.6s="checkInvoicePaymentStatus"
                 @endif>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold text-slate-900">Informasi Pembayaran Tagihan</div>
                    @if (! empty($paymentResult['invoice_number']))
                        <span class="font-mono text-[11px] text-slate-500">{{ $paymentResult['invoice_number'] }}</span>
                    @endif
                </div>

                @if ($paymentNotice)
                    <div class="rounded-xl {{ $payStatus === 'paid' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-sky-50 border-sky-200 text-sky-800' }} border px-3.5 py-2.5 text-xs font-medium">
                        {{ $paymentNotice }}
                    </div>
                @endif

                @if ($payStatus === 'paid')
                    <div class="rounded-xl bg-emerald-50/80 border border-emerald-200 p-4 space-y-2 text-emerald-900">
                        <div class="text-sm font-extrabold text-emerald-800">✅ Kwitansi Pembayaran Lunas</div>
                        <div class="grid sm:grid-cols-2 gap-1.5 text-xs">
                            <div>Invoice: <strong class="font-mono">{{ $paymentResult['invoice_number'] ?? '-' }}</strong></div>
                            <div>Total Dibayar: <strong class="font-mono">{{ \App\Support\Formatters::rupiah($totalPayable) }}</strong></div>
                            <div>Status Akun: <strong>Aktif · Normal</strong></div>
                            <div>Jatuh Tempo Berikutnya: <strong class="font-mono">{{ $member->next_due_date?->format('d M Y') ?? '-' }}</strong></div>
                        </div>
                    </div>
                @elseif ($payStatus === 'expired')
                    <div class="rounded-xl bg-rose-50 border border-rose-200 p-4 text-rose-800 space-y-2">
                        <div class="font-bold">Waktu pembayaran QRIS telah habis.</div>
                        <p>{{ $paymentResult['message'] ?? 'Silakan klik tombol Bayar Tagihan lagi untuk membuat QRIS baru.' }}</p>
                    </div>
                @else
                    @if ($isMeldaPay)
                        <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5 space-y-1.5">
                            <div class="flex justify-between text-slate-600">
                                <span>Tagihan Bulanan</span>
                                <span class="font-mono font-semibold text-slate-800">{{ \App\Support\Formatters::rupiah($baseAmt) }}</span>
                            </div>
                            @if ($buyerFee > 0)
                                <div class="flex justify-between text-slate-600">
                                    <span>Biaya Admin QRIS</span>
                                    <span class="font-mono font-semibold text-slate-800">{{ \App\Support\Formatters::rupiah($buyerFee) }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between pt-1.5 border-t border-slate-200 font-bold text-slate-900">
                                <span>Total Bayar</span>
                                <span class="font-mono text-sky-700">{{ \App\Support\Formatters::rupiah($totalPayable) }}</span>
                            </div>
                        </div>
                    @elseif (! empty($paymentResult['message']))
                        <p class="text-slate-600">{{ $paymentResult['message'] }}</p>
                    @endif

                    @if (! empty($paymentResult['qris_payload']) || ! empty($paymentResult['qris_image_url']))
                        <div class="flex flex-col items-center p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
                            @if (! empty($paymentResult['qris_payload']))
                                <div
                                    wire:key="member-qris-{{ md5((string) $paymentResult['qris_payload']) }}"
                                    x-data="{
                                        payload: @js($paymentResult['qris_payload']),
                                        draw() {
                                            if (!this.payload) return;
                                            if (window.renderQrCanvas) {
                                                window.renderQrCanvas(this.$refs.qrCanvas, this.payload, 224);
                                            } else {
                                                setTimeout(() => this.draw(), 120);
                                            }
                                        }
                                    }"
                                    x-init="$nextTick(() => draw())"
                                    class="flex flex-col items-center"
                                >
                                    <div wire:ignore>
                                        <canvas x-ref="qrCanvas" width="224" height="224" class="mx-auto rounded-lg bg-white p-1"></canvas>
                                    </div>
                                </div>
                            @else
                                <img src="{{ $paymentResult['qris_image_url'] }}" alt="QRIS Tagihan TRINET" class="w-56 h-56 mx-auto rounded-lg bg-white p-1 object-contain">
                            @endif

                            <div class="font-mono text-sm font-black text-sky-700">{{ \App\Support\Formatters::rupiah($totalPayable) }}</div>
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                {{ $isMeldaPay ? 'QRIS Otomatis MeldaPay · Aktif Instan' : 'Scan QRIS (Nominal Terisi Otomatis)' }}
                            </div>

                            @if ($payExpiresAt)
                                <div
                                    wire:key="member-countdown-{{ $paymentResult['gateway_reference'] ?? $activePaymentInvoiceId }}"
                                    wire:ignore
                                    x-data="{
                                        deadline: Date.now() + ({{ $remainingSec }} * 1000),
                                        remainingSec: {{ $remainingSec }},
                                        timer: null,
                                        init() {
                                            this.tick();
                                            this.timer = setInterval(() => this.tick(), 1000);
                                        },
                                        destroy() { if (this.timer) clearInterval(this.timer); },
                                        tick() {
                                            this.remainingSec = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));
                                            if (this.remainingSec === 0 && this.timer) clearInterval(this.timer);
                                        },
                                        formatted() {
                                            const m = String(Math.floor(this.remainingSec / 60)).padStart(2, '0');
                                            const s = String(this.remainingSec % 60).padStart(2, '0');
                                            return `${m}:${s}`;
                                        }
                                    }"
                                    class="text-center space-y-0.5 pt-1"
                                >
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11px] font-semibold"
                                         :class="remainingSec === 0 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-white border-slate-200 text-slate-700'">
                                        <span x-text="remainingSec > 0 ? 'Sisa waktu bayar:' : 'QRIS kedaluwarsa'"></span>
                                        <span x-show="remainingSec > 0" x-text="formatted()" class="font-mono font-bold"></span>
                                    </div>
                                    <div class="text-[10px] text-slate-400">
                                        Batas bayar: <strong class="font-mono text-slate-600">{{ \App\Support\Formatters::jakartaTime($payExpiresAt, 'H:i:s') }}</strong>
                                    </div>
                                </div>
                            @endif

                            @if ($isManualQris && ! empty($supportWa))
                                @php
                                    $invRef = $paymentResult['gateway_reference'] ?? ($openInvoice?->invoice_number ?? $member->access_code);
                                    $invAmt = \App\Support\Formatters::rupiah($totalPayable);
                                    $memberWaText = "Halo Admin TRINET, saya sudah bayar QRIS tagihan bulanan:\n\n"
                                        . "- Keluarga: {$member->family_name}\n"
                                        . "- Kode Akses: {$member->access_code}\n"
                                        . "- Ref Tagihan: {$invRef}\n"
                                        . "- Total Bayar: {$invAmt}\n\n"
                                        . "Berikut saya lampirkan bukti pembayarannya. Mohon konfirmasi ya, terima kasih.";
                                @endphp
                                <a href="https://wa.me/{{ $supportWa }}?text={{ rawurlencode($memberWaText) }}"
                                   target="_blank" rel="noopener noreferrer"
                                   class="mt-2 inline-flex items-center justify-center px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition">
                                    Konfirmasi Pembayaran via WhatsApp &rarr;
                                </a>
                            @endif
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                        @if ($isMeldaPay)
                            <div class="w-full max-w-md mx-auto rounded-xl bg-sky-50 border border-sky-200 px-3 py-2 text-[11px] text-sky-900 flex items-center justify-center gap-2 mb-1">
                                <span class="h-2 w-2 rounded-full bg-sky-500 animate-pulse shrink-0"></span>
                                <span>Status pembayaran dicek otomatis — akun langsung aktif begitu pembayaran QRIS diterima.</span>
                            </div>
                            <button type="button" wire:click="checkInvoicePaymentStatus" class="px-4 py-2 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white font-bold cursor-pointer">
                                🔄 Cek Status Pembayaran
                            </button>
                        @elseif (! empty($paymentResult['payment_url']) && ! $isManualQris)
                            <a href="{{ $paymentResult['payment_url'] }}" target="_blank" class="px-4 py-2 rounded-xl bg-sky-600 text-white font-bold">Lanjutkan ke Halaman Pembayaran &rarr;</a>
                        @elseif (! empty($paymentResult['whatsapp_url']))
                            <a href="{{ $paymentResult['whatsapp_url'] }}" target="_blank" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">Bayar & Konfirmasi ke Admin WhatsApp &rarr;</a>
                        @endif
                    </div>
                @endif
            </div>
        @endif

        {{-- Payment History Receipts --}}
        <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Riwayat Tagihan & Kwitansi</h2>
                <span class="text-[11px] font-mono text-slate-400">TRINET Billing</span>
            </div>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse ($member->invoices as $inv)
                    <div class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold text-slate-900">{{ $inv->invoice_number }}</div>
                            <div class="text-[11px] text-slate-500">Periode {{ $inv->billing_period }} · Tempo {{ $inv->due_date?->format('d M Y') }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-mono font-bold text-slate-900">{{ \App\Support\Formatters::rupiah($inv->amount_idr) }}</div>
                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $inv->status === 'paid' ? 'bg-emerald-50 text-emerald-700' : ($inv->status === 'overdue' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">
                                {{ $inv->status }} {{ $inv->payment_method ? '· '.$inv->payment_method : '' }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada tagihan yang diterbitkan.</div>
                @endforelse
            </div>
        </div>
    @endif
</div>
