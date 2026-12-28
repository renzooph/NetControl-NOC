<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\FamilyPackage;
use App\Models\SystemSetting;
use App\Models\VoucherProfile;
use App\Services\Family\FamilyBillingService;
use App\Services\Payment\QrisCheckoutService;
use App\Services\RouterOS\RouterProviderManager;
use App\Support\Formatters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Versioned JSON REST API v1 — Foundation for future TRINET Mobile App & Payment Webhooks.
 */
class TrinetApiController extends Controller
{
    /**
     * GET /api/v1/public/packages
     */
    public function publicPackages(): JsonResponse
    {
        $familyPackages = FamilyPackage::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (FamilyPackage $p) => [
                'id' => $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'description' => $p->description,
                'download_mbps' => $p->download_mbps,
                'upload_mbps' => $p->upload_mbps,
                'speed_label' => $p->speedLabel(),
                'recommended_devices' => $p->recommended_devices,
                'default_max_devices' => $p->default_max_devices,
                'monthly_price_idr' => (int) $p->monthly_price_idr,
                'monthly_price_formatted' => Formatters::rupiah($p->monthly_price_idr),
                'is_popular' => $p->is_popular,
            ]);

        $voucherPackages = VoucherProfile::query()
            ->where('is_active', true)
            ->where('is_archived', false)
            ->where('is_public_qris', true)
            ->orderBy('price_idr')
            ->get()
            ->map(fn (VoucherProfile $v) => [
                'id' => $v->id,
                'code' => $v->code,
                'name' => $v->name,
                'description' => $v->description,
                'download_mbps' => round($v->rate_limit_download_kbps / 1000, 2),
                'upload_mbps' => round($v->rate_limit_upload_kbps / 1000, 2),
                'speed_label' => $v->speedLabel(),
                'duration_label' => Formatters::duration($v->validity_seconds ?? $v->uptime_limit_seconds),
                'price_idr' => (int) $v->price_idr,
                'price_formatted' => Formatters::rupiah($v->price_idr),
            ]);

        return response()->json([
            'brand' => [
                'name' => SystemSetting::getValue('brand.name', 'TRINET'),
                'domain' => SystemSetting::getValue('brand.domain', 'trinet.web.id'),
                'support_email' => SystemSetting::getValue('brand.support_email', 'support@trinet.web.id'),
                'support_whatsapp' => SystemSetting::getValue('brand.support_whatsapp', '6281234567890'),
            ],
            'family_packages' => $familyPackages,
            'voucher_packages' => $voucherPackages,
        ]);
    }

    /**
     * POST /api/v1/member/auth
     * Authenticate family member via access_code OR phone_wa (plus optional PIN if set).
     */
    public function memberAuth(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'min:3', 'max:64'],
            'pin' => ['nullable', 'string', 'max:12'],
        ]);

        $member = $this->findMemberByIdentifier($validated['identifier']);
        if (! $member) {
            return response()->json(['message' => 'Kode Keluarga atau Nomor WhatsApp tidak ditemukan.'], 401);
        }

        if ($member->pin_hash && (empty($validated['pin']) || ! password_verify($validated['pin'], $member->pin_hash))) {
            return response()->json(['message' => 'PIN verifikasi tidak valid.'], 401);
        }

        $token = 'trn_'.Str::random(48);
        Cache::put('trinet:member_token:'.hash('sha256', $token), $member->id, now()->addDays(7));

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in_days' => 7,
            'member' => [
                'id' => $member->id,
                'family_name' => $member->family_name,
                'access_code' => $member->access_code,
                'status' => $member->status,
            ],
        ]);
    }

    /**
     * GET /api/v1/member/status
     */
    public function memberStatus(Request $request, RouterProviderManager $routers): JsonResponse
    {
        $member = $this->resolveAuthenticatedMember($request);
        if (! $member) {
            return response()->json(['message' => 'Unauthorized. Supply Bearer token from /api/v1/member/auth.'], 401);
        }

        $member->load(['package', 'router', 'invoices' => fn ($q) => $q->latest('id')->limit(12)]);
        $router = $member->router ?? $routers->primaryRouter();
        $activeDevices = 0;
        if ($router) {
            $activeList = $routers->forRouter($router)->getHotspotActiveUsers($router);
            $activeDevices = collect($activeList)
                ->filter(fn ($u) => strcasecmp((string) ($u['user'] ?? $u['username'] ?? ''), $member->access_code) === 0)
                ->count();
        }

        return response()->json([
            'member' => [
                'id' => $member->id,
                'family_name' => $member->family_name,
                'access_code' => $member->access_code,
                'status' => $member->status,
                'package_name' => $member->package?->name ?? 'Custom Family Plan',
                'download_mbps' => $member->effectiveDownloadMbps(),
                'upload_mbps' => $member->effectiveUploadMbps(),
                'speed_label' => $member->speedLabel(),
                'active_devices' => $activeDevices,
                'max_devices' => (int) $member->max_devices,
                'monthly_price_idr' => (int) $member->monthly_price_idr,
                'monthly_price_formatted' => Formatters::rupiah($member->monthly_price_idr),
                'billing_day' => (int) $member->billing_day,
                'next_due_date' => $member->next_due_date?->toDateString(),
                'days_remaining' => $member->daysUntilDue(),
            ],
            'invoices' => $member->invoices->map(fn (FamilyInvoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'billing_period' => $inv->billing_period,
                'amount_idr' => (int) $inv->amount_idr,
                'amount_formatted' => Formatters::rupiah($inv->amount_idr),
                'due_date' => $inv->due_date?->toDateString(),
                'status' => $inv->status,
                'payment_method' => $inv->payment_method,
                'paid_at' => $inv->paid_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * POST /api/v1/member/invoices/{invoice}/pay
     */
    public function payMemberInvoice(Request $request, FamilyInvoice $invoice, FamilyBillingService $billing): JsonResponse
    {
        $member = $this->resolveAuthenticatedMember($request);
        if (! $member || $invoice->family_member_id !== $member->id) {
            return response()->json(['message' => 'Unauthorized or invoice does not belong to this member.'], 403);
        }

        $result = $billing->createInvoicePaymentSession($invoice, $request->input('provider'));

        return response()->json($result, $result['success'] ? 200 : 202);
    }

    /**
     * POST /api/v1/webhooks/duitku & /api/v1/webhooks/doku
     * Automatically routes TRN-INV-* to FamilyBillingService and ORD-* to QrisCheckoutService.
     */
    public function handleNamedWebhook(string $provider, Request $request, FamilyBillingService $familyBilling, QrisCheckoutService $qrisCheckout): JsonResponse
    {
        $provider = strtolower($provider);
        $orderCode = (string) ($request->input('merchantOrderId') ?? $request->input('order.invoice_number') ?? $request->input('order_id') ?? '');

        if (str_starts_with(strtoupper($orderCode), 'TRN-INV-')) {
            $res = $familyBilling->handleGatewayWebhook($provider, $request);
        } else {
            $res = $qrisCheckout->handleWebhook($provider, $request);
        }

        return response()->json([
            'status' => $res['status'],
            'message' => $res['message'],
        ], $res['http_status']);
    }

    protected function resolveAuthenticatedMember(Request $request): ?FamilyMember
    {
        $bearer = $request->bearerToken();
        if (! $bearer) {
            return null;
        }

        $memberId = Cache::get('trinet:member_token:'.hash('sha256', $bearer));

        return $memberId ? FamilyMember::query()->find($memberId) : null;
    }

    protected function findMemberByIdentifier(string $identifier): ?FamilyMember
    {
        $clean = strtoupper(trim($identifier));
        $digits = preg_replace('/\D+/', '', $identifier) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return FamilyMember::query()
            ->whereRaw('UPPER(access_code) = ?', [$clean])
            ->when(strlen($digits) >= 8, fn ($q) => $q->orWhere('phone_wa', $digits)->orWhere('phone_wa', '0'.substr($digits, 2)))
            ->first();
    }
}
