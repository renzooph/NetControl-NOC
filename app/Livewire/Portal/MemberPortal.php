<?php

namespace App\Livewire\Portal;

use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\SystemSetting;
use App\Services\Family\FamilyBillingService;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\RouterOS\RouterProviderManager;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.public', ['showMobileNav' => true])]
#[Title('Portal Member Keluarga')]
class MemberPortal extends Component
{
    public string $identifier = '';

    public string $pin = '';

    public ?int $memberId = null;

    public ?string $errorMessage = null;

    public ?array $paymentResult = null;

    public ?int $activePaymentInvoiceId = null;

    public ?string $paymentNotice = null;

    public function mount(?string $code = null, ?string $token = null): void
    {
        if ($code && $token) {
            $member = FamilyMember::query()
                ->whereRaw('UPPER(access_code) = ?', [strtoupper(trim($code))])
                ->first();

            if ($member && $member->verifyDirectToken($token)) {
                $this->memberId = $member->id;
                session(['trinet_member_id' => $member->id]);

                return;
            }

            $this->errorMessage = 'Tautan akses langsung tidak valid atau sudah kedaluwarsa.';
        }

        $savedId = session('trinet_member_id');
        if ($savedId && FamilyMember::query()->whereKey($savedId)->exists()) {
            $this->memberId = (int) $savedId;
        }
    }

    public function signIn(): void
    {
        $this->errorMessage = null;
        $this->validate([
            'identifier' => ['required', 'string', 'min:3', 'max:64'],
        ]);

        $rateKey = 'trinet-member-login:'.request()->ip();
        if (RateLimiter::tooManyAttempts($rateKey, 12)) {
            $this->errorMessage = 'Terlalu banyak percobaan. Coba lagi dalam 1 menit.';

            return;
        }
        RateLimiter::hit($rateKey, 60);

        $clean = strtoupper(trim($this->identifier));
        $digits = preg_replace('/\D+/', '', $this->identifier) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        $member = FamilyMember::query()
            ->whereRaw('UPPER(access_code) = ?', [$clean])
            ->when(strlen($digits) >= 8, fn ($q) => $q->orWhere('phone_wa', $digits)->orWhere('phone_wa', '0'.substr($digits, 2)))
            ->first();

        if (! $member) {
            $this->errorMessage = 'Kode Keluarga atau Nomor WhatsApp tidak terdaftar.';

            return;
        }

        if ($member->pin_hash && (trim($this->pin) === '' || ! password_verify($this->pin, $member->pin_hash))) {
            $this->errorMessage = 'PIN tidak cocok.';

            return;
        }

        $this->memberId = $member->id;
        session(['trinet_member_id' => $member->id]);
    }

    public function signOut(): void
    {
        $this->memberId = null;
        $this->paymentResult = null;
        $this->activePaymentInvoiceId = null;
        $this->paymentNotice = null;
        session()->forget('trinet_member_id');
    }

    public function payInvoice(int $invoiceId, FamilyBillingService $billing): void
    {
        if (! $this->memberId) {
            return;
        }

        $this->paymentNotice = null;
        $invoice = FamilyInvoice::query()
            ->where('family_member_id', $this->memberId)
            ->findOrFail($invoiceId);

        $this->activePaymentInvoiceId = $invoice->id;
        $this->paymentResult = $billing->createInvoicePaymentSession($invoice);
    }

    public function payEarlyNow(FamilyBillingService $billing): void
    {
        if (! $this->memberId) {
            return;
        }

        $this->paymentNotice = null;
        $member = FamilyMember::query()->findOrFail($this->memberId);
        $invoice = FamilyInvoice::query()
            ->where('family_member_id', $member->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->latest('id')
            ->first() ?? $billing->generateInvoice($member);

        $this->activePaymentInvoiceId = $invoice->id;
        $this->paymentResult = $billing->createInvoicePaymentSession($invoice);
    }

    public function checkInvoicePaymentStatus(FamilyBillingService $billing): void
    {
        if (! $this->memberId || ! $this->activePaymentInvoiceId) {
            return;
        }

        $invoice = FamilyInvoice::query()
            ->where('family_member_id', $this->memberId)
            ->find($this->activePaymentInvoiceId);

        if (! $invoice) {
            return;
        }

        $res = $billing->syncPaymentStatus($invoice);
        $fresh = $res['invoice'];
        $this->paymentNotice = $res['message'];

        if ($res['status'] === 'paid') {
            $this->paymentResult = [
                'success' => true,
                'status' => 'paid',
                'provider' => $fresh->payment_gateway ?: $fresh->payment_method,
                'invoice_id' => $fresh->id,
                'invoice_number' => $fresh->invoice_number,
                'amount_idr' => (int) $fresh->amount_idr,
                'fee_idr' => (int) $fresh->fee_idr,
                'total_paid_idr' => $fresh->effectiveTotalPayableIdr(),
                'paid_at' => $fresh->paid_at?->toIso8601String(),
                'message' => 'Pembayaran Lunas! Status akun Anda kini Aktif · Normal.',
            ];
        } elseif ($res['status'] === 'expired') {
            $this->paymentResult = array_merge($this->paymentResult ?? [], [
                'status' => 'expired',
                'message' => $res['message'],
            ]);
        }
    }

    public function render(RouterProviderManager $routers, FamilyBillingService $billing, PaymentGatewayManager $gateways)
    {
        $member = null;
        $activeDevices = 0;
        $pppSession = ['online' => false];

        if ($this->memberId) {
            $member = FamilyMember::query()
                ->with(['package', 'router', 'invoices' => fn ($q) => $q->latest('id')->limit(12)])
                ->find($this->memberId);

            if ($member) {
                $router = $member->router ?? $routers->primaryRouter();
                if ($router) {
                    $provider = $routers->forRouter($router);
                    if ($member->connection_mode === 'pppoe') {
                        $ppp = collect($provider->getPppActiveConnections($router))
                            ->first(fn ($c) => strcasecmp((string) ($c['name'] ?? ''), $member->access_code) === 0);
                        if ($ppp) {
                            $pppSession = [
                                'online' => true,
                                'address' => $ppp['address'] ?? '-',
                                'uptime' => $ppp['uptime'] ?? '-',
                            ];
                        }
                    } else {
                        $activeList = $provider->getHotspotActiveUsers($router);
                        $activeDevices = collect($activeList)
                            ->filter(fn ($u) => strcasecmp((string) ($u['user'] ?? $u['username'] ?? ''), $member->access_code) === 0)
                            ->count();
                    }
                }

                // Ensure member has an open invoice if within H-5 or overdue
                if ($member->daysUntilDue() <= 5 && ! $member->invoices->whereIn('status', ['unpaid', 'overdue'])->first()) {
                    $billing->generateInvoice($member);
                    $member->load(['invoices' => fn ($q) => $q->latest('id')->limit(12)]);
                }
            }
        }

        $defaultGateway = $gateways->resolveDefaultGateway(allowSandboxFallback: false);

        return view('livewire.portal.member-portal', [
            'member' => $member,
            'activeDevices' => $activeDevices,
            'pppSession' => $pppSession,
            'defaultGatewayProvider' => $defaultGateway?->provider,
            'supportWa' => preg_replace('/\D+/', '', (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890')),
        ]);
    }
}
