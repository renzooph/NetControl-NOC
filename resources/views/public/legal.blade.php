@php
    $titles = [
        'tentang' => 'Tentang TRINET',
        'syarat-ketentuan' => 'Syarat & Ketentuan Layanan',
        'kebijakan-privasi' => 'Kebijakan Privasi',
        'kebijakan-pengembalian' => 'Kebijakan Pengembalian Dana (Refund Policy)',
    ];
    $pageTitle = $titles[$page] ?? 'Informasi TRINET';
@endphp
<x-layouts.public :title="$pageTitle">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 py-12">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-10 space-y-6">
            <div class="border-b border-slate-100 pb-5">
                <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">Dokumen Resmi · trinet.web.id</div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">{{ $pageTitle }}</h1>
                <p class="text-xs text-slate-500 mt-2">Terakhir diperbarui: {{ date('d M Y') }} · {{ $legalEntity }}</p>
            </div>

            <div class="space-y-4 text-sm text-slate-600 leading-relaxed">
                @if ($page === 'tentang')
                    <p><strong>TRINET (trinet.web.id)</strong> adalah layanan manajemen jaringan lokal, Hotspot Wi-Fi, dan paket akses internet komunitas/rumahan yang mengutamakan kestabilan koneksi, transparansi tarif, serta kemudahan pembayaran non-tunai.</p>
                    <p>Seluruh jaringan kami dilengkapi pengelolaan antrean pintar <strong>CAKE Anti-Lag QoS</strong> di atas router MikroTik RouterOS v7 untuk meminimalkan latensi pada aktivitas belajar online, bekerja dari rumah (WFH), streaming, dan gaming keluarga.</p>
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs space-y-1">
                        <div><strong>Alamat Operasional:</strong> {{ $address }}</div>
                        <div><strong>Email Resmi:</strong> {{ $supportEmail }}</div>
                        <div><strong>WhatsApp Dukungan:</strong> +{{ $supportWa }}</div>
                    </div>
                @elseif ($page === 'syarat-ketentuan')
                    <h2 class="font-bold text-slate-900 text-base">1. Ruang Lingkup Layanan</h2>
                    <p>TRINET menyediakan layanan manajemen jaringan lokal, akses Hotspot Wi-Fi berbasis voucher digital, dan paket bulanan rumah tangga/komunitas di area cakupan jaringan TRINET.</p>
                    <h2 class="font-bold text-slate-900 text-base">2. Aktivasi & Masa Berlaku</h2>
                    <p>Voucher digital dikirimkan secara otomatis setelah pembayaran terverifikasi oleh sistem payment gateway. Masa berlaku voucher dihitung sejak login pertama atau sesuai ketentuan paket yang dipilih.</p>
                    <h2 class="font-bold text-slate-900 text-base">3. Tagihan Bulanan & Masa Tenggang</h2>
                    <p>Pelanggan bulanan keluarga wajib menyelesaikan pembayaran sebelum atau pada tanggal jatuh tempo (tempo) masing-masing. Masa tenggang berlaku 3 hari sebelum sistem menerapkan Soft-Isolir (1 Mbps) sementara hingga pembayaran diselesaikan.</p>
                    <h2 class="font-bold text-slate-900 text-base">4. Penggunaan Wajar</h2>
                    <p>Pelanggan dilarang menyalahgunakan jaringan untuk aktivitas melanggar hukum, serangan jaringan (DDoS/scanning), atau memperjualbelikan kembali akses tanpa persetujuan pengelola TRINET.</p>
                @elseif ($page === 'kebijakan-privasi')
                    <h2 class="font-bold text-slate-900 text-base">1. Data yang Kami Kumpulkan</h2>
                    <p>TRINET hanya mengumpulkan data minimum yang diperlukan untuk operasional jaringan dan penagihan: nama pelanggan/keluarga, nomor WhatsApp, alamat pemasangan, kode akses, alamat MAC/IP perangkat lokal, dan catatan transaksi pembayaran.</p>
                    <h2 class="font-bold text-slate-900 text-base">2. Keamanan Data & Pembayaran</h2>
                    <p>Pembayaran QRIS dan Virtual Account diproses melalui mitra Payment Gateway berizin (Duitku / DOKU / Midtrans). TRINET tidak pernah menyimpan informasi kartu, PIN perbankan, atau saldo e-wallet pelanggan. Kredensial sistem dienkripsi di server.</p>
                    <h2 class="font-bold text-slate-900 text-base">3. Kontak Privasi</h2>
                    <p>Permintaan perubahan atau penghapusan data pelanggan dapat dikirimkan ke email resmi <a href="mailto:{{ $supportEmail }}" class="text-sky-600 underline">{{ $supportEmail }}</a>.</p>
                @else
                    <h2 class="font-bold text-slate-900 text-base">1. Ketentuan Pengembalian Dana (Refund)</h2>
                    <p>Pembelian voucher digital yang sudah berhasil diterbitkan dan digunakan untuk login bersifat final dan tidak dapat dibatalkan.</p>
                    <h2 class="font-bold text-slate-900 text-base">2. Kondisi yang Berhak Menerima Refund / Penggantian</h2>
                    <ul class="list-disc list-inside space-y-1">
                        <li>Pembayaran terverifikasi lunas oleh Payment Gateway namun sistem gagal menerbitkan kode voucher dalam 15 menit.</li>
                        <li>Terjadi pembayaran ganda (double payment) untuk nomor pesanan atau tagihan yang sama.</li>
                        <li>Voucher tidak dapat digunakan akibat kesalahan teknis murni dari sistem TRINET.</li>
                    </ul>
                    <h2 class="font-bold text-slate-900 text-base">3. Prosedur Klaim</h2>
                    <p>Ajukan klaim maksimal 2×24 jam dengan menyertakan Order ID / Nomor Invoice dan bukti pembayaran melalui WhatsApp <strong>+{{ $supportWa }}</strong> atau email <strong>{{ $supportEmail }}</strong>. Proses pengembalian dana dilakukan dalam 1–3 hari kerja.</p>
                @endif
            </div>
        </div>
    </div>
</x-layouts.public>
