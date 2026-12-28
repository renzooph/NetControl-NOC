<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\Voucher;
use App\Models\VoucherBatch;
use App\Models\VoucherSale;
use App\Services\Finance\FinancialReportService;
use App\Services\Hotspot\CaptivePortalGeneratorService;
use App\Services\Voucher\VoucherGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HotspotExportController extends Controller
{
    public function printVouchers(Request $request): View
    {
        $format = in_array($request->string('format')->toString(), ['thermal58', 'thermal80', 'a4', 'a5', 'card', 'grid'], true)
            ? $request->string('format')->toString()
            : 'thermal58';

        $vouchers = collect();

        if ($request->filled('sale_id')) {
            $sale = VoucherSale::query()->with(['items.voucher.profile', 'router'])->findOrFail($request->integer('sale_id'));
            // Resellers can only print their own sales
            if ($request->user()->hasRole('reseller') && ! $request->user()->hasRole('super_admin') && ! $request->user()->hasRole('admin')) {
                abort_unless($sale->reseller_id && $sale->reseller_id === $request->user()->reseller?->id, 403);
            }
            $vouchers = $sale->items->pluck('voucher')->filter();
        } elseif ($request->filled('batch_id')) {
            $batch = VoucherBatch::query()->with(['vouchers.profile', 'router'])->findOrFail($request->integer('batch_id'));
            $vouchers = $batch->vouchers;
        } elseif ($request->filled('ids')) {
            $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
            $query = Voucher::query()->with(['profile', 'router'])->whereIn('id', array_slice($ids, 0, 200));
            if ($request->user()->hasRole('reseller') && ! $request->user()->hasRole('super_admin') && ! $request->user()->hasRole('admin')) {
                $query->where('reseller_user_id', $request->user()->id);
            }
            $vouchers = $query->get();
        }

        $brand = [
            'wifi_name' => SystemSetting::getValue('hotspot.wifi_name', config('netcontrol.hotspot.wifi_name', 'TRINET Wi-Fi')),
            'wifi_ssid' => SystemSetting::getValue('hotspot.wifi_ssid', config('netcontrol.hotspot.wifi_ssid', 'TRINET-Hotspot')),
            'support_contact' => SystemSetting::getValue('hotspot.support_contact', config('netcontrol.hotspot.support_contact', 'support@trinet.web.id')),
            'login_url' => SystemSetting::getValue('hotspot.login_url', config('netcontrol.hotspot.hotspot_login_url', 'http://login.trinet.web.id/login')),
            'qr_mode' => SystemSetting::getValue('hotspot.qr_mode', config('netcontrol.hotspot.qr_mode', 'portal_only')),
            'logo_url' => SystemSetting::getValue('hotspot.logo_url', ''),
            'instructions' => SystemSetting::getValue('hotspot.login_instructions', 'Hubungkan ke Wi-Fi TRINET, buka login.trinet.web.id, lalu masukkan kode voucher.'),
        ];

        return view('hotspot.print-vouchers', [
            'vouchers' => $vouchers,
            'format' => $format,
            'brand' => $brand,
        ]);
    }

    public function downloadBatchCsv(VoucherBatch $batch, VoucherGeneratorService $generator): Response
    {
        $csv = $generator->exportBatchCsv($batch);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$batch->batch_code.'.csv"',
        ]);
    }

    public function downloadCaptivePortalZip(Request $request, CaptivePortalGeneratorService $portalGenerator): BinaryFileResponse
    {
        $zipPath = $portalGenerator->createZip([
            'theme' => $request->string('theme', 'modern-dark')->toString(),
            'network_name' => $request->string('network_name', (string) config('netcontrol.hotspot.wifi_name'))->toString(),
            'ssid' => $request->string('ssid', (string) config('netcontrol.hotspot.wifi_ssid'))->toString(),
            'accent_color' => $request->string('accent_color', '#4F46E5')->toString(),
            'contact_info' => $request->string('contact_info', (string) config('netcontrol.hotspot.support_contact'))->toString(),
            'buy_url' => $request->string('buy_url', (string) config('netcontrol.hotspot.portal_url'))->toString(),
            'logo_url' => $request->string('logo_url', '')->toString(),
        ]);

        return response()->download($zipPath, 'mikrotik-hotspot-portal.zip')->deleteFileAfterSend(true);
    }

    public function exportFinanceCsv(Request $request, FinancialReportService $reports): Response
    {
        $csv = $reports->exportSalesCsv([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'channel' => $request->query('channel'),
            'payment_method' => $request->query('payment_method'),
            'profile_id' => $request->query('profile_id'),
            'router_id' => $request->query('router_id'),
            'reseller_id' => $request->query('reseller_id'),
            'include_simulated' => $request->boolean('include_simulated'),
        ]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="netcontrol-sales-'.now()->format('Ymd-His').'.csv"',
        ]);
    }
}
