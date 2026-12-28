<?php

namespace App\Livewire\Portal;

use App\Models\PaymentGateway;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Services\Payment\Adapters\SandboxGatewayAdapter;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\QrisCheckoutService;
use App\Services\RouterOS\RouterProviderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.public', ['showMobileNav' => true])]
#[Title('Beli Voucher Wi-Fi')]
class BuyVoucher extends Component
{
    public string $category = 'all'; // all, daily, weekly, monthly

    public ?int $selectedProfileId = null;

    public int $quantity = 1;

    public string $customerWhatsapp = '';

    public ?int $activeOrderId = null;

    public ?string $lookupPin = null;

    public ?string $errorMessage = null;

    public ?string $statusNotice = null;

    public function selectProfile(int $profileId): void
    {
        $this->selectedProfileId = $profileId;
        $this->errorMessage = null;
    }

    public function createOrder(QrisCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        $this->statusNotice = null;

        $this->validate([
            'selectedProfileId' => ['required', 'integer', 'exists:voucher_profiles,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'customerWhatsapp' => ['nullable', 'string', 'max:25'],
        ]);

        try {
            $profile = VoucherProfile::query()
                ->where('is_active', true)
                ->where('is_public_qris', true)
                ->where('is_archived', false)
                ->findOrFail($this->selectedProfileId);

            $result = $checkout->createOrder(
                profile: $profile,
                quantity: $this->quantity,
                customerWhatsapp: $this->customerWhatsapp ?: null,
                idempotencyKey: 'web-'.Str::uuid()->toString(),
            );

            $this->activeOrderId = $result['order']->id;
            $this->lookupPin = $result['lookup_pin'];
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function checkPaymentStatus(QrisCheckoutService $checkout, PaymentGatewayManager $gateways): void
    {
        if (! $this->activeOrderId) {
            return;
        }

        $order = VoucherOrder::query()->with(['gateway', 'items.voucher'])->find($this->activeOrderId);
        if (! $order) {
            return;
        }

        if ($order->payment_status === 'pending' && $order->expires_at->isPast()) {
            $order->forceFill(['payment_status' => 'expired'])->save();
            $this->statusNotice = 'Waktu pembayaran telah habis (Expired).';

            return;
        }

        if ($order->payment_status === 'paid' && $order->fulfillment_status !== 'fulfilled') {
            $checkout->fulfillOrder($order);
            $this->statusNotice = 'Memverifikasi pembuatan voucher di router...';

            return;
        }

        if ($order->payment_status === 'pending' && $order->gateway && $order->gateway->provider !== 'sandbox' && $order->gateway->provider !== 'manual_qris') {
            $adapter = $gateways->adapter($order->gateway->provider);
            $remote = $adapter->queryTransactionStatus($order->gateway, $order);
            if ($remote['verified'] && $remote['status'] === 'paid' && ($remote['amount_idr'] === null || $remote['amount_idr'] === (int) $order->amount_idr)) {
                $order->forceFill(['payment_status' => 'paid', 'paid_at' => now()->utc()])->save();
                $checkout->fulfillOrder($order);
                $this->statusNotice = 'Pembayaran terverifikasi oleh server gateway!';

                return;
            }
        }

        $this->statusNotice = 'Status saat ini: '.strtoupper($order->payment_status).' / '.strtoupper($order->fulfillment_status);
    }

    /**
     * Only available for SANDBOX orders (Simulation Mode). Fires a real HMAC-signed webhook through QrisCheckoutService.
     */
    public function simulateSandboxPayment(QrisCheckoutService $checkout, SandboxGatewayAdapter $sandbox): void
    {
        if (! $this->activeOrderId) {
            return;
        }

        $order = VoucherOrder::query()->with('gateway')->find($this->activeOrderId);
        if (! $order || ! $order->is_simulated || $order->gateway?->provider !== 'sandbox') {
            $this->errorMessage = 'Simulasi pembayaran hanya tersedia untuk gateway Sandbox.';

            return;
        }

        $payload = json_encode([
            'event_id' => 'sbx-ui-'.$order->order_code.'-paid',
            'order_code' => $order->order_code,
            'reference' => $order->gateway_reference,
            'amount_idr' => (int) $order->amount_idr,
            'currency' => 'IDR',
            'status' => 'paid',
        ]);

        $sig = hash_hmac('sha256', (string) $payload, $sandbox->signingSecret($order->gateway));
        $req = Request::create('/api/v1/webhooks/payment/sandbox', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $sig,
        ], (string) $payload);

        $res = $checkout->handleWebhook('sandbox', $req);
        // Ensure immediate fulfillment in sync/dev environments
        $fresh = $order->fresh();
        if ($fresh && $fresh->payment_status === 'paid' && $fresh->fulfillment_status !== 'fulfilled') {
            $checkout->fulfillOrder($fresh);
        }

        $this->statusNotice = $res['message'];
    }

    public function resetOrder(): void
    {
        $this->activeOrderId = null;
        $this->lookupPin = null;
        $this->errorMessage = null;
        $this->statusNotice = null;
    }

    public function render(PaymentGatewayManager $gateways, RouterProviderManager $routers)
    {
        $allProfiles = VoucherProfile::query()
            ->where('is_active', true)
            ->where('is_public_qris', true)
            ->where('is_archived', false)
            ->orderBy('price_idr')
            ->get();

        $profiles = $allProfiles->filter(function (VoucherProfile $p) {
            if ($this->category === 'all') {
                return true;
            }
            $secs = (int) ($p->validity_seconds ?? $p->uptime_limit_seconds ?? 0);

            return match ($this->category) {
                'daily' => $secs <= 86400 * 2,
                'weekly' => $secs > 86400 * 2 && $secs <= 86400 * 10,
                'monthly' => $secs > 86400 * 10,
                default => true,
            };
        })->values();

        $activeOrder = $this->activeOrderId
            ? VoucherOrder::query()->with(['profile', 'gateway', 'items.voucher'])->find($this->activeOrderId)
            : null;

        $isSim = $routers->isSimulationActive();
        $defaultGateway = $gateways->resolveDefaultGateway(allowSandboxFallback: $isSim);
        $supportWa = preg_replace('/\D+/', '', (string) \App\Models\SystemSetting::getValue('brand.support_whatsapp', '6281234567890'));

        return view('livewire.portal.buy-voucher', [
            'profiles' => $profiles,
            'selectedProfile' => $allProfiles->firstWhere('id', $this->selectedProfileId),
            'activeOrder' => $activeOrder,
            'defaultGateway' => $defaultGateway,
            'isSimulatedMode' => $isSim,
            'supportWa' => $supportWa,
        ]);
    }
}
