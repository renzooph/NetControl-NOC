<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Models\PaymentGateway;
use App\Models\Reseller;
use App\Models\ResellerWallet;
use App\Models\Router;
use App\Models\ServicePlan;
use App\Models\User;
use App\Models\VoucherProfile;
use Illuminate\Database\Seeder;

class HotspotVoucherSeeder extends Seeder
{
    public function run(): void
    {
        $router = Router::query()->where('is_primary', true)->first() ?? Router::query()->first();

        // 1. Payment Gateway Registry (Real providers strictly marked NOT CONFIGURED until credentials added)
        $gateways = [
            [
                'provider' => 'midtrans',
                'display_name' => 'Midtrans Core API (QRIS)',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'fee_percent' => 0.70,
                'config_notes' => 'Requires Midtrans Server Key & Merchant ID. Configure at Settings → Payment Gateway.',
            ],
            [
                'provider' => 'tripay',
                'display_name' => 'Tripay Payment Gateway (QRIS)',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'fee_flat_idr' => 750,
                'fee_percent' => 0.70,
                'config_notes' => 'Requires Tripay API Key, Private Key, and Merchant Code.',
            ],
            [
                'provider' => 'pixpayz',
                'display_name' => 'Pixpayz QRIS Adapter',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'config_notes' => 'Requires official Pixpayz API endpoint, Merchant ID, API Key, and Signature Secret.',
            ],
            [
                'provider' => 'digitalpedia',
                'display_name' => 'DigitalPedia QRIS Adapter',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'config_notes' => 'Requires official DigitalPedia API credentials & webhook secret.',
            ],
            [
                'provider' => 'generic_qris',
                'display_name' => 'Generic HTTP QRIS Provider',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'config_notes' => 'Configurable REST endpoint + HMAC-SHA256 webhook signature secret.',
            ],
            [
                'provider' => 'manual_qris',
                'display_name' => 'Manual Static QRIS (Admin Confirmation)',
                'environment' => 'production',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'config_notes' => 'Upload/enter static QRIS EMV payload; admin verifies payment manually before fulfillment.',
            ],
            [
                'provider' => 'sandbox',
                'display_name' => 'Sandbox Simulator (Testing Only)',
                'environment' => 'sandbox',
                'is_active' => ! app()->environment('production'),
                'is_default' => ! app()->environment('production'),
                'is_configured' => true,
                'config_notes' => 'Generates deterministic local EMV-style test QRIS & signed sandbox webhook callbacks. Never counts as production revenue.',
            ],
        ];

        foreach ($gateways as $gw) {
            PaymentGateway::query()->firstOrCreate(
                ['provider' => $gw['provider']],
                array_merge($gw, ['callback_url' => rtrim((string) config('app.url'), '/').'/api/v1/webhooks/payment/'.$gw['provider']])
            );
        }

        // 2. Starter Editable Voucher Package Templates (all editable/archivable in UI)
        $profiles = [
            ['code' => 'VC-2H', 'name' => '2 Jam Express', 'price' => 2000, 'reseller' => 1500, 'cost' => 500, 'dl' => 5000, 'ul' => 2000, 'uptime' => 7200, 'validity' => 7200, 'type' => 'validity', 'color' => '#0EA5E9'],
            ['code' => 'VC-5H', 'name' => '5 Jam Hemat', 'price' => 3000, 'reseller' => 2200, 'cost' => 700, 'dl' => 5000, 'ul' => 2000, 'uptime' => 18000, 'validity' => 18000, 'type' => 'validity', 'color' => '#06B6D4'],
            ['code' => 'VC-1D', 'name' => '1 Hari Full', 'price' => 5000, 'reseller' => 3800, 'cost' => 1000, 'dl' => 8000, 'ul' => 3000, 'uptime' => null, 'validity' => 86400, 'type' => 'validity', 'color' => '#4F46E5'],
            ['code' => 'VC-3D', 'name' => '3 Hari Santai', 'price' => 10000, 'reseller' => 8000, 'cost' => 2000, 'dl' => 10000, 'ul' => 4000, 'uptime' => null, 'validity' => 259200, 'type' => 'validity', 'color' => '#8B5CF6'],
            ['code' => 'VC-7D', 'name' => '7 Hari Mingguan', 'price' => 20000, 'reseller' => 16500, 'cost' => 4000, 'dl' => 10000, 'ul' => 4000, 'uptime' => null, 'validity' => 604800, 'type' => 'validity', 'color' => '#10B981'],
            ['code' => 'VC-15D', 'name' => '15 Hari Hemat', 'price' => 35000, 'reseller' => 29000, 'cost' => 7000, 'dl' => 12000, 'ul' => 5000, 'uptime' => null, 'validity' => 1296000, 'type' => 'validity', 'color' => '#F59E0B'],
            ['code' => 'VC-30D', 'name' => '30 Hari Bulanan', 'price' => 50000, 'reseller' => 42000, 'cost' => 10000, 'dl' => 15000, 'ul' => 5000, 'uptime' => null, 'validity' => 2592000, 'type' => 'validity', 'color' => '#EC4899'],
        ];

        foreach ($profiles as $p) {
            VoucherProfile::query()->firstOrCreate(
                ['code' => $p['code']],
                [
                    'router_id' => $router?->id,
                    'name' => $p['name'],
                    'description' => "Paket Hotspot {$p['name']} — kecepatan hingga ".($p['dl'] / 1000).' Mbps.',
                    'price_idr' => $p['price'],
                    'reseller_price_idr' => $p['reseller'],
                    'cost_price_idr' => $p['cost'],
                    'rate_limit_download_kbps' => $p['dl'],
                    'rate_limit_upload_kbps' => $p['ul'],
                    'uptime_limit_seconds' => $p['uptime'],
                    'validity_seconds' => $p['validity'],
                    'shared_users' => 1,
                    'mac_binding' => false,
                    'expiration_type' => $p['type'],
                    'mikrotik_profile_name' => 'nc-'.strtolower($p['code']),
                    'keepalive_timeout' => '2m',
                    'is_active' => true,
                    'is_public_qris' => true,
                    'color_hex' => $p['color'],
                ]
            );
        }

        // 3. Default Notification Templates (Editable by Admin)
        $templates = [
            ['event_key' => 'voucher_sold', 'channel' => 'telegram', 'name' => 'Voucher Terjual', 'body_template' => "[SALE] {sale_number} | Paket: {package_name} x{quantity} | Total: {amount} | Channel: {channel} | Kasir: {actor}"],
            ['event_key' => 'qris_paid', 'channel' => 'both', 'name' => 'Pembayaran QRIS Berhasil', 'body_template' => "Terima kasih! Pesanan {order_code} ({package_name}) LUNAS ({amount}). Kode Voucher Anda: {voucher_code}. Selamat berselancar!"],
            ['event_key' => 'qris_failed', 'channel' => 'telegram', 'name' => 'Pembayaran QRIS Gagal/Expired', 'body_template' => "[QRIS FAILED] Order {order_code} gagal/kedaluwarsa ({reason})."],
            ['event_key' => 'voucher_expired', 'channel' => 'telegram', 'name' => 'Voucher Kedaluwarsa', 'body_template' => "[EXPIRED] Voucher {username} ({package_name}) telah kedaluwarsa dan dinonaktifkan."],
            ['event_key' => 'router_offline', 'channel' => 'telegram', 'name' => 'Router Offline', 'body_template' => "[ALERT] Router {router_name} tidak dapat dijangkau: {error}"],
            ['event_key' => 'sync_failed', 'channel' => 'telegram', 'name' => 'Sinkronisasi Router Gagal', 'body_template' => "[SYNC FAILED] Operasi {operation} pada {router_name} gagal: {error}"],
            ['event_key' => 'reseller_low_balance', 'channel' => 'telegram', 'name' => 'Saldo Reseller Menipis', 'body_template' => "[LOW BALANCE] Saldo reseller {reseller_name} tersisa {balance}. Segera lakukan top up."],
            ['event_key' => 'reseller_deposit', 'channel' => 'telegram', 'name' => 'Deposit Reseller Masuk', 'body_template' => "[DEPOSIT] Reseller {reseller_name} top up {amount}. Saldo baru: {balance}."],
            ['event_key' => 'reseller_sale', 'channel' => 'telegram', 'name' => 'Penjualan Reseller', 'body_template' => "[RESELLER SALE] {reseller_name} menjual {package_name} x{quantity} ({amount})."],
            ['event_key' => 'sale_refunded', 'channel' => 'telegram', 'name' => 'Transaksi Refund', 'body_template' => "[REFUND] Transaksi {sale_number} sebesar {amount} direfund. Alasan: {reason}"],
            ['event_key' => 'fulfillment_failed', 'channel' => 'telegram', 'name' => 'Kegagalan Fulfillment Voucher', 'body_template' => "[CRITICAL] Order {order_code} SUDAH DIBAYAR tetapi pembuatan user MikroTik gagal: {error}. Retry otomatis dijadwalkan."],
        ];

        foreach ($templates as $tpl) {
            NotificationTemplate::query()->firstOrCreate(['event_key' => $tpl['event_key']], $tpl);
        }

        // 4. Starter RT/RW Net Monthly Plans (PPPoE / Static IP)
        $plans = [
            ['code' => 'PPPOE-10M', 'name' => 'Rumahan 10 Mbps (PPPoE)', 'service_type' => 'pppoe', 'price_idr' => 150000, 'download_kbps' => 10000, 'upload_kbps' => 5000, 'mikrotik_profile' => 'pppoe-10m'],
            ['code' => 'PPPOE-20M', 'name' => 'Keluarga 20 Mbps (PPPoE)', 'service_type' => 'pppoe', 'price_idr' => 220000, 'download_kbps' => 20000, 'upload_kbps' => 10000, 'mikrotik_profile' => 'pppoe-20m'],
            ['code' => 'STATIC-30M', 'name' => 'Usaha 30 Mbps (Static IP)', 'service_type' => 'static_ip', 'price_idr' => 325000, 'download_kbps' => 30000, 'upload_kbps' => 15000, 'mikrotik_profile' => 'static-30m'],
        ];

        foreach ($plans as $plan) {
            ServicePlan::query()->firstOrCreate(
                ['code' => $plan['code']],
                array_merge($plan, ['router_id' => $router?->id, 'is_active' => true])
            );
        }

        // 5. Dev Reseller profile if local dev reseller user exists
        if (! app()->environment('production')) {
            $resellerUser = User::query()->where('email', 'reseller@netcontrol.local')->first();
            if ($resellerUser) {
                $reseller = Reseller::query()->firstOrCreate(
                    ['user_id' => $resellerUser->id],
                    [
                        'business_name' => 'Konter 3 Bersaudara 01',
                        'phone' => '081234567890',
                        'model_type' => 'hybrid',
                        'commission_percent' => 10.0,
                        'low_balance_threshold_idr' => 50000,
                        'is_active' => true,
                    ]
                );
                ResellerWallet::query()->firstOrCreate(
                    ['reseller_id' => $reseller->id],
                    ['balance_idr' => 250000, 'total_deposited_idr' => 250000]
                );
            }
        }
    }
}
