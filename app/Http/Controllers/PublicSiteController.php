<?php

namespace App\Http\Controllers;

use App\Models\FamilyPackage;
use App\Models\SystemSetting;
use App\Models\VoucherProfile;
use App\Services\Hotspot\CaptivePortalGeneratorService;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function home(): View
    {
        return view('public.home', [
            'familyPackages' => FamilyPackage::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'voucherPackages' => VoucherProfile::query()
                ->where('is_active', true)
                ->where('is_archived', false)
                ->where('is_public_qris', true)
                ->orderBy('price_idr')
                ->limit(4)
                ->get(),
            'supportWa' => preg_replace('/\D+/', '', (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890')),
            'supportEmail' => (string) SystemSetting::getValue('brand.support_email', 'support@trinet.web.id'),
            'address' => (string) SystemSetting::getValue('brand.address', 'Jl. Raya Komunitas Digital No. 12, Indonesia'),
        ]);
    }

    public function packages(): View
    {
        return view('public.packages', [
            'familyPackages' => FamilyPackage::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'voucherPackages' => VoucherProfile::query()
                ->where('is_active', true)
                ->where('is_archived', false)
                ->where('is_public_qris', true)
                ->orderBy('price_idr')
                ->get(),
            'supportWa' => preg_replace('/\D+/', '', (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890')),
        ]);
    }

    public function legal(string $page): View
    {
        abort_unless(in_array($page, ['tentang', 'syarat-ketentuan', 'kebijakan-privasi', 'kebijakan-pengembalian'], true), 404);

        return view('public.legal', [
            'page' => $page,
            'supportEmail' => (string) SystemSetting::getValue('brand.support_email', 'support@trinet.web.id'),
            'supportWa' => preg_replace('/\D+/', '', (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890')),
            'address' => (string) SystemSetting::getValue('brand.address', 'Jl. Raya Komunitas Digital No. 12, Indonesia'),
            'legalEntity' => (string) SystemSetting::getValue('brand.legal_entity', 'TRINET — Layanan Manajemen Jaringan Lokal, Hotspot Wi-Fi & Paket Akses Internet Komunitas/Rumahan'),
        ]);
    }

    public function captivePreview(CaptivePortalGeneratorService $generator): View
    {
        $files = $generator->generateFiles(['theme' => 'trinet-minimal-light']);

        return view('public.captive-preview', [
            'loginHtml' => $files['login.html'],
            'statusHtml' => $files['status.html'],
            'css' => $files['style.css'],
        ]);
    }
}
