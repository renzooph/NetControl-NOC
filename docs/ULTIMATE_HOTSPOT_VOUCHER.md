# NetControl NOC — Ultimate RT/RW Net & Hotspot Voucher Platform

Dokumentasi teknis lengkap untuk arsitektur, integrasi MikroTik RouterOS v7 (RB750Gr3 / hEX), modul Hotspot Voucher, Cashier POS, Reseller Wallet & Stock Distribution, QRIS Self-Service (`/buy`), Captive Portal Generator, Billing Bulanan RT/RW Net (PPPoE / Static IP / Hotspot), Keuangan & Rekonsiliasi, Automation Engine, dan Deployment Produksi.

---

## 1. Arsitektur Sistem

NetControl NOC dibangun sebagai platform terpadu di atas **Laravel 12 + Livewire 4 + PostgreSQL 16 + Redis 7 + Nginx + Docker Compose**:

- **Strict Backend Gateway:** Browser/pelanggan **tidak pernah** menghubungi MikroTik REST API secara langsung. Seluruh operasi melewati `RouterProviderInterface` (`RouterProviderManager` → `MikroTikRouterProvider` atau `MockRouterProvider`) melalui private VPN WireGuard (`10.70.0.0/24`).
- **Modular Service Layer:**
  - `VoucherGeneratorService` — generator 1–500 voucher collision-safe + export CSV.
  - `VoucherSyncService` — sinkronisasi MikroTik berbasis `.id`, circuit breaker, exponential backoff retry, pelacakan first-login, engine kedaluwarsa (`uptime`, `validity`, `hybrid`, `quota`, `combined`), MAC lock, dan Reconciliation Engine.
  - `VoucherSalesService` — transaksi penjualan atomik (`DB::transaction` + `lockForUpdate()` + idempotency key) untuk Admin, Kasir POS, Reseller, dan QRIS + workflow Refund/Revoke.
  - `ResellerWalletService` — ledger wallet immutable dengan `lockForUpdate()` untuk mencegah negative balance dan double-spending + stock distribution.
  - `QrisCheckoutService` & `PaymentGatewayManager` — checkout publik `/buy`, 7 adapter gateway (`PaymentGatewayInterface`), validasi webhook signature/nominal/currency/merchant/idempotency, fulfillment lock & auto-retry.
  - `WalledGardenService` — konfigurasi & verifikasi domain Walled Garden terukur (menolak wildcard luas).
  - `CaptivePortalGeneratorService` — generator paket HTML Hotspot MikroTik (CHAP/PAP MD5) + export ZIP.
  - `RtrwBillingService` — langganan bulanan PPPoE/Static IP/Hotspot terintegrasi dengan tabel `clients`, invoice, isolir otomatis & reaktivasi.
  - `FinancialReportService` — pemisahan tegas data produksi vs simulasi, laporan laba rugi (Gross vs Modal/Fee/Diskon/Komisi/Refund/Net Profit), export CSV & rekonsiliasi.
  - `NotificationCenterService` — template pesan editable untuk Telegram & WhatsApp Official API.
  - `VoucherImportService` — import CSV Mikhmon/spreadsheet dengan preview, validasi & deteksi duplikat.

---

## 2. Database Schema

Seluruh nilai moneter disimpan sebagai **integer Rupiah (`unsignedBigInteger`/`bigInteger`)**, bukan floating point. Seluruh timestamp disimpan dalam **UTC** dan ditampilkan dalam **Asia/Jakarta (WIB)**.

### Tabel Hotspot & Voucher (`2026_12_26_100010`)
- `voucher_profiles` — paket voucher (harga normal, reseller, modal, rate limit/burst, tipe expiration, kuota, shared users, MAC binding, publik QRIS, warna).
- `voucher_batches` — riwayat batch generator 1–500 voucher.
- `vouchers` — stok voucher dengan **3 status terpisah**: `stock_status` (`available`, `reserved`, `sold`, `revoked`), `sync_status` (`generated`, `pending_sync`, `synced`, `sync_failed`), `auth_status` (`unused`, `active`, `expired`, `disabled`). Password disimpan terenkripsi (`password_encrypted`).
- `voucher_activity_logs` — audit trail siklus hidup setiap voucher.
- `voucher_imports` — riwayat import CSV Mikhmon & error report.

### Tabel Reseller & POS (`2026_12_26_100020`)
- `resellers`, `reseller_wallets`, `reseller_transactions` (immutable ledger dengan `idempotency_key` unik), `reseller_inventory`.
- `cashier_sessions`, `voucher_sales` (omzet, modal, fee, diskon, komisi, net profit, `is_simulated`), `voucher_sale_items`.

### Tabel Payment & QRIS (`2026_12_26_100030`)
- `payment_gateways` (kredensial terenkripsi di `credentials_encrypted`, tidak pernah diekspos ke frontend).
- `voucher_orders` (`order_code`, `lookup_token_hash`, `payment_status`, `fulfillment_status`, `is_simulated`), `voucher_order_items`.
- `payment_transactions`, `payment_webhook_events` (`event_key` unik untuk proteksi duplikat webhook).

### Tabel RT/RW Net Billing, Sync & Notifikasi (`2026_12_26_100040`)
- Ekstensi `routers`: `last_successful_sync_at`, `circuit_open_until`, `tls_ca_cert_path`, `hotspot_dns_name`, `wifi_ssid`.
- `router_sync_logs`, `walled_garden_entries`, `notification_templates`, `customer_notifications`.
- `service_plans`, `customer_subscriptions` (FK ke `clients`), `billing_invoices`, `billing_plan_histories`.

---

## 3. Seluruh Fitur Utama

1. **Paket Voucher Dinamis** (tidak hardcoded; 7 template awal editable + duplikasi + arsip + sync ke MikroTik).
2. **Voucher Generator 1–500** + preview + batch history + CSV download + **Mikhmon CSV Importer**.
3. **MikroTik RouterOS v7 Integration** (Hotspot Profiles, `.id`-based Hotspot Users, Active Users + Kick, Hosts + IP Binding Bypass/Block, Walled Garden, PPPoE Secrets, Multi-Router).
4. **Cashier POS** (`/pos` — layout ringan terpisah, mobile-first, shift kasir, copy, WhatsApp share, Thermal 58mm/80mm/A4/A5/Card/Grid print).
5. **Reseller & Distributor** (Prepaid Wallet Ledger + Stock Distribution + Portal Reseller terisolasi `/reseller`).
6. **QRIS Self-Service Portal** (`/buy` & `/order/check` dengan PIN 6-digit / verifikasi WhatsApp).
7. **Captive Portal Generator** (4 tema modern + CHAP/PAP MD5 + tombol beli QRIS + download ZIP).
8. **RT/RW Net Billing Bulanan** (PPPoE, Static IP, Hotspot, invoice, isolir otomatis, reaktivasi otomatis).
9. **Keuangan, Laba Rugi & Rekonsiliasi** (segregasi tegas produksi vs sandbox, export CSV, print/PDF).
10. **Automation Engine & Notification Center** (Scheduler + Redis Queue + Telegram & WhatsApp Official API).

---

## 4. Daftar Route

| Route | Method | Akses / Permission | Keterangan |
|---|---|---|---|
| `/buy` | GET | Publik (`throttle:60,1`) | Portal pembelian voucher QRIS mandiri |
| `/order/check` | GET | Publik (`throttle:60,1`) | Cek pesanan (Order ID + PIN/WA) |
| `/api/v1/webhooks/payment/{provider}` | POST | Signed Webhook (`throttle:120,1`) | Callback webhook terverifikasi |
| `/hotspot` | GET | `hotspot.view` | Dashboard Hotspot Advanced |
| `/hotspot/packages` | GET | `voucher.view` | Manajemen Paket Voucher |
| `/hotspot/generate` | GET | `voucher.generate` | Generator 1–500 & Mikhmon CSV Importer |
| `/hotspot/vouchers` | GET | `voucher.view` | Semua Voucher + Bulk Sync/Print |
| `/hotspot/vouchers/print` | GET | `voucher.print` | Template Cetak 58mm/80mm/A4/A5/Card/Grid |
| `/hotspot/batches/{batch}/csv` | GET | `voucher.view` | Export CSV Batch |
| `/hotspot/active` | GET | `hotspot.view` | Active Users, Kick, Hosts & IP Binding |
| `/hotspot/sales` | GET | `voucher.view` | Riwayat Penjualan & Refund |
| `/hotspot/resellers` | GET | `reseller.manage` | Manajemen Reseller, Wallet & Distribusi Stok |
| `/hotspot/qris-orders` | GET | `payment.view` | QRIS Orders, Manual Confirm & Webhook Log |
| `/hotspot/portal` | GET | `router.manage` | Generator Captive Portal MikroTik |
| `/hotspot/portal/download-zip` | GET | `router.manage` | Download ZIP Captive Portal |
| `/hotspot/settings` | GET | `router.manage` | Walled Garden, Template Cetak, Rekonsiliasi & Multi-Router |
| `/pos` | GET | `voucher.sell` | Halaman Kasir / POS (layout terpisah ringan) |
| `/reseller` | GET | `voucher.sell` | Portal Reseller terisolasi |
| `/billing` | GET | `billing.manage` | Pelanggan Bulanan PPPoE/Static IP & Invoice |
| `/finance` | GET | `reports.view` | Laporan Keuangan, Profit & Rekonsiliasi |
| `/finance/export-csv` | GET | `reports.export` | Export CSV Laporan Penjualan |
| `/notifications` | GET | `settings.manage` | Notification Center & Template |
| `/settings/payment-gateways` | GET | `settings.manage` | Konfigurasi 7 Payment Gateway |

---

## 5. Role & Permission (RBAC)

- **Super Admin (`super_admin`)**: Akses penuh seluruh modul & konfigurasi sistem.
- **Admin (`admin`)**: Mengelola voucher, paket, kasir, reseller, billing, laporan, pembayaran, dan router.
- **Network Administrator (`network_admin`)**: Monitoring NOC, bandwidth, hotspot, dan manajemen router.
- **Cashier (`cashier`)**: Hanya akses `/pos`, penjualan, cetak voucher, dan riwayat transaksinya sendiri. **Diblokir** dari router credentials, payment secrets, user management, dan system settings.
- **Reseller (`reseller`)**: Hanya akses `/reseller` (saldo, stok, penjualan & laporannya sendiri). **Diblokir** dari data reseller lain dan seluruh halaman admin/router/settings.
- **Technician (`technician`)**: Monitoring router, devices, active hotspot users, dan clients.
- **Viewer (`viewer`)**: Read-only dashboard & laporan.
- **Customer (`customer`)**: Portal pelanggan dasar.

---

## 6. Konfigurasi MikroTik RB750Gr3 (hEX) & WireGuard

1. Pastikan RouterOS minimal **v7.12+**.
2. Konfigurasikan interface WireGuard (`wg-noc`) menuju VPS sehingga MikroTik dapat terhubung meskipun di belakang NAT/CGNAT ISP.
3. Aktifkan Hotspot Server pada interface LAN/Bridge:
   ```rsc
   /ip hotspot profile set [find] html-directory=hotspot login-by=http-chap,http-pap,mac-cookie
   ```
4. **Jangan ekspos** port REST API (`443`), WinBox (`8291`), SSH (`22`), atau WebFig (`80`) ke interface WAN! Batasi akses hanya melalui interface `wg-noc`.

---

## 7. Konfigurasi RouterOS v7 REST API (Least Privilege)

Buat dua akun terpisah (jangan gunakan user `admin` bawaan):

```rsc
/user group add name=noc-monitor policy=read,rest-api
/user group add name=noc-control policy=read,write,test,rest-api
/user add name=netcontrol-ro group=noc-monitor password="GANTI_PASSWORD_KUAT_RO"
/user add name=netcontrol-ctrl group=noc-control password="GANTI_PASSWORD_KUAT_CTRL"
/ip service set www-ssl disabled=no port=443 certificate=noc-api-cert address=10.70.0.0/24
/ip service set www disabled=yes
```

Masukkan IP VPN (`10.70.0.2`), port `443`, `Use HTTPS = ON`, `Verify SSL = ON` di halaman **Router Management**, lalu klik **Test Connection & Auto-Detect**.

---

## 8. Konfigurasi Payment Gateway

Buka **Settings → Payment Gateways**:
- **Midtrans**: Isi `Server Key` (`SB-Mid-server-...` untuk Sandbox atau `Mid-server-...` untuk Production). Signature diverifikasi menggunakan `SHA512(order_id + status_code + gross_amount + ServerKey)`.
- **Tripay**: Isi `Merchant Code`, `API Key`, dan `Private Key (Secret Key)`. Webhook diverifikasi menggunakan HMAC-SHA256 `X-Callback-Signature`.
- **Pixpayz / DigitalPedia / Generic QRIS**: Tetap berstatus **Not Configured** sampai Anda memasukkan `Official API Endpoint`, `API Key`, dan `Signature Secret` resmi dari penyedia.
- **Manual QRIS**: Masukkan string QRIS statis atau URL gambar QRIS; admin mengonfirmasi pembayaran secara manual di menu **QRIS Orders**.
- **QRIS Sandbox Simulator**: Hanya untuk pengujian dalam Simulation Mode. Transaksi sandbox diberi flag `is_simulated = true` dan otomatis dikecualikan dari laporan keuangan produksi.

---

## 9. Konfigurasi Webhook QRIS

Daftarkan URL webhook berikut di dashboard payment gateway Anda:
- Midtrans: `https://noc.3bersaudaraa.web.id/api/v1/webhooks/payment/midtrans`
- Tripay: `https://noc.3bersaudaraa.web.id/api/v1/webhooks/payment/tripay`
- Generic QRIS: `https://noc.3bersaudaraa.web.id/api/v1/webhooks/payment/generic_qris`

Keamanan webhook: validasi signature kriptografis, kecocokan `order_code`, nominal Rupiah, mata uang `IDR`, `merchant_id`, dan proteksi duplikat idempotent via `payment_webhook_events.event_key`.

---

## 10. Konfigurasi Walled Garden

Buka **Hotspot & Walled Garden** lalu klik **Auto Configure**. Sistem hanya mendaftarkan domain spesifik (`noc.3bersaudaraa.web.id` dan domain gateway pembayaran yang aktif) tanpa wildcard luas (`*`). Pastikan DNS forwarding MikroTik, aturan firewall forward untuk port 443/53, dan sertifikat TLS valid pada domain publik sudah aktif.

---

## 11. Upload Captive Portal

1. Buka **Captive Portal**, pilih salah satu dari 4 tema, sesuaikan nama Wi-Fi, SSID, kontak, dan URL `/buy`.
2. Klik **Download ZIP Template Hotspot**.
3. Ekstrak dan upload seluruh file (`login.html`, `status.html`, `logout.html`, `error.html`, `redirect.html`, `style.css`, `md5.js`) ke direktori `/hotspot` (atau `/flash/hotspot`) di MikroTik via WinBox Files atau SFTP.

---

## 12. Operasional Kasir / POS

1. Login menggunakan akun ber-role `cashier` (otomatis diarahkan ke `/pos`).
2. Klik **Buka Shift Kasir**, pilih kartu paket, jumlah, metode bayar, lalu klik **Terbitkan Voucher Sekarang**.
3. Gunakan tombol **Copy**, **WA**, atau **Cetak Thermal 58mm / 80mm** (menggunakan CSS `@media print` standar untuk printer Bluetooth/USB).

---

## 13. Operasional Reseller

1. Admin membuat akun reseller di **Hotspot & Voucher → Reseller & Wallet** (pilih model `Prepaid`, `Stock Distribution`, atau `Hybrid`).
2. Untuk `Prepaid`, admin menambahkan saldo via tombol **Wallet → Deposit**. Untuk `Stock Distribution`, admin mengirim stok via tombol **Kirim Stok**.
3. Reseller login dan otomatis masuk ke `/reseller` untuk menerbitkan voucher serta memantau saldo, stok, komisi, dan mutasi wallet miliknya sendiri.

---

## 14 & 15. Queue & Scheduler Configuration (RB750Gr3-Optimized)

Jalankan worker dan scheduler di container/VPS (sudah dikonfigurasi di `docker-compose.yml`):
- Queue Worker: `php artisan queue:work redis --sleep=3 --tries=3 --timeout=180`
- Scheduler: `php artisan schedule:work` (atau cron `* * * * * php artisan schedule:run`)

Jadwal otomatis (`routes/console.php`):
- `SyncHotspotActiveUsersJob` — setiap 1 menit (dengan cache 45 detik agar CPU RB750Gr3 tetap ringan).
- `CheckVoucherExpirationsJob` — setiap 2 menit (memproses expired termasuk saat pelanggan offline).
- `ExpirePendingOrdersJob` — setiap 2 menit (menandai order kedaluwarsa & retry fulfillment order lunas).
- `RetryFailedRouterSyncsJob` — setiap 5 menit (retry voucher gagal sinkron).
- `ReconcileRouterJob` — setiap 15 menit (rekonsiliasi database vs MikroTik).
- `CheckMonthlyBillingIsolationJob` — harian pukul 00:15 UTC.
- `SendDailySalesSummaryJob` — harian pukul 16:55 UTC (23:55 WIB).

---

## 16. Environment Variables

Lihat `.env.example` untuk daftar lengkap variabel tanpa credential asli:
- `NOC_PUBLIC_DOMAIN`, `HOTSPOT_PORTAL_URL`, `HOTSPOT_WIFI_NAME`, `HOTSPOT_WIFI_SSID`, `HOTSPOT_SUPPORT_CONTACT`, `HOTSPOT_LOGIN_URL`, `HOTSPOT_QR_MODE`
- `QRIS_ORDER_EXPIRY_MINUTES`, `ROUTER_CIRCUIT_THRESHOLD`, `ROUTER_CIRCUIT_COOLDOWN`, `HOTSPOT_ACTIVE_CACHE_TTL`
- `TELEGRAM_ENABLED`, `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`
- `WHATSAPP_ENABLED`, `WHATSAPP_PROVIDER`, `WHATSAPP_API_URL`, `WHATSAPP_API_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`

---

## 17. Troubleshooting

- **Order QRIS Lunas tapi voucher belum muncul**: Cek menu **QRIS Orders**, lihat pesan `fulfillment_error` (biasanya router/VPN putus sementara), lalu klik **Retry Fulfillment**. Pembayaran tetap aman dan tidak akan menagih ulang pelanggan.
- **Circuit Breaker Router Terbuka**: Setelah 5 kegagalan beruntun ke MikroTik, sync otomatis berhenti sementara (default 180 detik) agar antrean tidak menumpuk. Periksa tunnel WireGuard dan status REST API `www-ssl`.
- **Webhook ditolak HTTP 401/422**: Periksa tab **Webhook Events** di **QRIS Orders** untuk melihat detail error (signature mismatch, nominal tidak sama, atau currency bukan IDR).

---

## 18. Backup & Recovery

- Database PostgreSQL dibackup harian melalui `scripts/backup-db.sh`.
- Konfigurasi MikroTik disnapshot secara terjadwal pukul 03:00 UTC di menu **Backups** (tanpa mengekspor password plaintext).
- Data voucher yang memiliki riwayat penjualan/transaksi **tidak dihapus permanen**; gunakan status `disabled`/`revoked` dan soft-delete untuk integritas audit.

---

## 19. Deployment Instructions (VPS Ubuntu 22.04 + Docker)

```bash
git pull origin main
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --class=RolesAndPermissionsSeeder --force
docker compose exec app php artisan db:seed --class=HotspotVoucherSeeder --force
docker compose exec app php artisan optimize:clear
```

> **Catatan Keamanan:** Jangan pernah menjalankan `migrate:fresh` atau `db:wipe` pada server produksi. Pastikan `.env` produksi tidak tertimpa dan password default dev tidak aktif di environment `production`.
