<?php

namespace Database\Seeders;

use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\FamilyPackage;
use App\Models\PaymentGateway;
use App\Models\Router;
use App\Models\SystemSetting;
use App\Models\VoucherProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TrinetSeeder extends Seeder
{
    public function run(): void
    {
        $router = Router::query()->where('is_primary', true)->first() ?? Router::query()->first();

        // 1. TRINET Brand & KYC-Ready Storefront Defaults (Editable from Admin Settings)
        $defaults = [
            'brand.name' => 'TRINET',
            'brand.domain' => 'trinet.web.id',
            'brand.tagline' => 'Internet Rumahan & Hotspot Lokal yang Stabil, Cepat, dan Transparan',
            'brand.support_email' => 'support@trinet.web.id',
            'brand.support_whatsapp' => '6281234567890',
            'brand.address' => 'Jl. Raya Komunitas Digital No. 12, Indonesia (Ubah di Pengaturan Admin)',
            'brand.legal_entity' => 'TRINET — Layanan Manajemen Jaringan Lokal & Hotspot Komunitas',
            'hotspot.wifi_name' => 'TRINET Wi-Fi',
            'hotspot.wifi_ssid' => 'TRINET-Hotspot',
            'hotspot.login_url' => 'http://login.trinet.web.id/login',
            'hotspot.support_contact' => 'support@trinet.web.id',
            'monitoring.probe_targets' => '1.1.1.1,8.8.8.8',
        ];

        foreach ($defaults as $key => $val) {
            if (SystemSetting::getValue($key) === null) {
                SystemSetting::setValue($key, $val, 'brand');
            }
        }

        // 2. Register MeldaPay, Duitku & DOKU Payment Gateways (explicitly Not Configured until keys set)
        $trinetGateways = [
            [
                'provider' => 'meldapay',
                'display_name' => 'MeldaPay (QRIS Otomatis)',
                'environment' => 'production',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'min_amount_idr' => 1000,
                'max_amount_idr' => 10000000,
                'fee_flat_idr' => 0,
                'fee_percent' => 0,
                'config_notes' => 'QRIS otomatis via MeldaPay (https://meldapay.com). Mendukung API Key production & sandbox (SBX_).',
                'callback_url' => 'https://trinet.web.id/api/webhooks/meldapay',
            ],
            [
                'provider' => 'duitku',
                'display_name' => 'Duitku (QRIS & Virtual Account)',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'fee_flat_idr' => 0,
                'fee_percent' => 0.70,
                'config_notes' => 'Requires Duitku Merchant Code & API Key. Configure in Settings → Payment Gateways or .env.',
            ],
            [
                'provider' => 'doku',
                'display_name' => 'DOKU Jokul (QRIS & Virtual Account)',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'is_configured' => false,
                'fee_flat_idr' => 0,
                'fee_percent' => 0.70,
                'config_notes' => 'Requires DOKU Client-Id & Secret Key. Configure in Settings → Payment Gateways or .env.',
            ],
        ];

        foreach ($trinetGateways as $gw) {
            PaymentGateway::query()->firstOrCreate(
                ['provider' => $gw['provider']],
                array_merge(['callback_url' => 'https://trinet.web.id/api/v1/webhooks/'.$gw['provider']], $gw)
            );
        }

        // Update existing webhook URLs from legacy domain if still pointing to old domain
        PaymentGateway::query()
            ->where('callback_url', 'like', '%3bersaudaraa%')
            ->get()
            ->each(function (PaymentGateway $gw) {
                $gw->update(['callback_url' => 'https://trinet.web.id/api/v1/webhooks/payment/'.$gw->provider]);
            });

        // 3. Seed 3 Preset TRINET Family Monthly Packages
        $familyPackages = [
            [
                'slug' => 'trinet-home-lite',
                'name' => 'TRINET Home Lite',
                'description' => 'Pas untuk keluarga kecil atau kos. Lancar dipakai belajar online, scrolling, dan nonton video HD.',
                'download_mbps' => 15.00,
                'upload_mbps' => 10.00,
                'burst_download_mbps' => 20.00,
                'burst_upload_mbps' => 12.00,
                'recommended_devices' => '3–5 Perangkat',
                'default_max_devices' => 5,
                'monthly_price_idr' => 125000,
                'mikrotik_profile_name' => 'trinet-home-lite',
                'is_popular' => false,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'trinet-home-family',
                'name' => 'TRINET Home Family',
                'description' => 'Paket favorit di rumah: nyaman untuk mabar, kerja dari rumah, dan nonton Smart TV barengan.',
                'download_mbps' => 25.00,
                'upload_mbps' => 15.00,
                'burst_download_mbps' => 35.00,
                'burst_upload_mbps' => 20.00,
                'recommended_devices' => '5–8 Perangkat',
                'default_max_devices' => 8,
                'monthly_price_idr' => 175000,
                'mikrotik_profile_name' => 'trinet-home-family',
                'is_popular' => true,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'trinet-home-pro',
                'name' => 'TRINET Home Pro',
                'description' => 'Kecepatan ekstra kencang dan stabil untuk rumah ramai, bikin konten, atau usaha rumahan.',
                'download_mbps' => 40.00,
                'upload_mbps' => 25.00,
                'burst_download_mbps' => 50.00,
                'burst_upload_mbps' => 30.00,
                'recommended_devices' => '8–15 Perangkat',
                'default_max_devices' => 12,
                'monthly_price_idr' => 250000,
                'mikrotik_profile_name' => 'trinet-home-pro',
                'is_popular' => false,
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        $pkgMap = [];
        foreach ($familyPackages as $fp) {
            $pkgMap[$fp['slug']] = FamilyPackage::query()->firstOrCreate(
                ['slug' => $fp['slug']],
                array_merge($fp, ['router_id' => $router?->id])
            );
        }

        // 4. Seed 8 Realistic Editable Sample Family Members (Keluarga 1–8) with staggered due dates & varied pricing
        if (FamilyMember::query()->count() === 0) {
            $today = now('Asia/Jakarta');
            $samples = [
                ['name' => 'Keluarga Pak Budi', 'code' => 'KEL-BUDI', 'wa' => '6281210000001', 'pkg' => 'trinet-home-family', 'price' => 175000, 'day' => 5, 'devices' => 6, 'status' => 'active', 'due_offset' => 10, 'addr' => 'Blok A No. 01'],
                ['name' => 'Keluarga Ibu Sari', 'code' => 'KEL-SARI', 'wa' => '6281210000002', 'pkg' => 'trinet-home-lite', 'price' => 120000, 'day' => 8, 'devices' => 4, 'status' => 'active', 'due_offset' => 14, 'addr' => 'Blok A No. 04'],
                ['name' => 'Keluarga Pak Hendra', 'code' => 'KEL-HENDRA', 'wa' => '6281210000003', 'pkg' => 'trinet-home-pro', 'price' => 250000, 'day' => 10, 'devices' => 10, 'status' => 'due_soon', 'due_offset' => 2, 'addr' => 'Blok B No. 02'],
                ['name' => 'Keluarga Pak Agus', 'code' => 'KEL-AGUS', 'wa' => '6281210000004', 'pkg' => 'trinet-home-family', 'price' => 150000, 'day' => 15, 'devices' => 6, 'status' => 'active', 'due_offset' => 18, 'addr' => 'Blok B No. 07'],
                ['name' => 'Keluarga Ibu Rina', 'code' => 'KEL-RINA', 'wa' => '6281210000005', 'pkg' => 'trinet-home-lite', 'price' => 125000, 'day' => 18, 'devices' => 5, 'status' => 'grace_period', 'due_offset' => -1, 'addr' => 'Blok C No. 03'],
                ['name' => 'Keluarga Pak Wahyu', 'code' => 'KEL-WAHYU', 'wa' => '6281210000006', 'pkg' => 'trinet-home-family', 'price' => 175000, 'day' => 20, 'devices' => 7, 'status' => 'active', 'due_offset' => 21, 'addr' => 'Blok C No. 09'],
                ['name' => 'Keluarga Pak Dedi', 'code' => 'KEL-DEDI', 'wa' => '6281210000007', 'pkg' => 'trinet-home-pro', 'price' => 225000, 'day' => 25, 'devices' => 12, 'status' => 'active', 'due_offset' => 26, 'addr' => 'Blok D No. 01'],
                ['name' => 'Keluarga Ibu Dewi', 'code' => 'KEL-DEWI', 'wa' => '6281210000008', 'pkg' => 'trinet-home-lite', 'price' => 115000, 'day' => 28, 'devices' => 4, 'status' => 'isolated', 'due_offset' => -5, 'addr' => 'Blok D No. 06'],
            ];

            foreach ($samples as $s) {
                $pkg = $pkgMap[$s['pkg']];
                $dueDate = $today->copy()->addDays($s['due_offset'])->toDateString();

                $member = new FamilyMember([
                    'router_id' => $router?->id,
                    'family_package_id' => $pkg->id,
                    'family_name' => $s['name'],
                    'phone_wa' => $s['wa'],
                    'address_note' => $s['addr'],
                    'connection_mode' => 'hotspot_multi_user',
                    'access_code' => $s['code'],
                    'max_devices' => $s['devices'],
                    'mac_cookie_enabled' => true,
                    'monthly_price_idr' => $s['price'],
                    'billing_day' => $s['day'],
                    'next_due_date' => $dueDate,
                    'grace_period_days' => 3,
                    'isolation_mode' => 'soft_throttle',
                    'status' => $s['status'],
                    'isolated_at' => $s['status'] === 'isolated' ? now()->utc()->subDays(2) : null,
                    'is_simulated' => true,
                ]);
                $member->setPlainPassword($s['code']);
                $member->save();

                // Seed current-period invoice for due_soon / grace_period / isolated families
                if (in_array($s['status'], ['due_soon', 'grace_period', 'isolated'], true)) {
                    FamilyInvoice::query()->firstOrCreate(
                        ['family_member_id' => $member->id, 'billing_period' => $today->format('Y-m')],
                        [
                            'invoice_number' => 'TRN-INV-'.$today->format('Ym').'-'.str_pad((string) $member->id, 3, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(3)),
                            'amount_idr' => $member->monthly_price_idr,
                            'due_date' => $dueDate,
                            'status' => $s['status'] === 'isolated' ? 'overdue' : 'unpaid',
                        ]
                    );
                }
            }
        }

        // 5. Ensure VoucherProfile descriptions show clean Mbps branding
        VoucherProfile::query()->get()->each(function (VoucherProfile $p) {
            $dlMbps = round($p->rate_limit_download_kbps / 1000, 1);
            if (! $p->description || str_contains($p->description, '3Bersaudara') || str_contains($p->description, 'k /')) {
                $p->update([
                    'description' => "Paket Hotspot TRINET {$p->name} — kecepatan hingga {$dlMbps} Mbps.",
                ]);
            }
        });
    }
}
