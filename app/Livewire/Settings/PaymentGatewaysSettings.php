<?php

namespace App\Livewire\Settings;

use App\Models\PaymentGateway;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Security\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Payment Gateways (QRIS)')]
class PaymentGatewaysSettings extends Component
{
    public ?int $editingId = null;

    public string $environment = 'sandbox';

    public string $merchantId = '';

    public string $apiEndpoint = '';

    public string $apiKey = '';

    public string $serverKey = '';

    public string $secretKey = '';

    public string $signatureSecret = '';

    public string $staticQrisPayload = '';

    public string $qrisImageUrl = '';

    public int $minAmountIdr = 1000;

    public int $maxAmountIdr = 5000000;

    public int $feeFlatIdr = 0;

    public float $feePercent = 0;

    public bool $isActive = false;

    public bool $isDefault = false;

    public function editGateway(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $gw = PaymentGateway::query()->findOrFail($id);
        $this->editingId = $gw->id;
        $this->environment = $gw->environment;
        $this->merchantId = (string) ($gw->merchant_id ?? '');
        $this->minAmountIdr = (int) $gw->min_amount_idr;
        $this->maxAmountIdr = (int) $gw->max_amount_idr;
        $this->feeFlatIdr = (int) $gw->fee_flat_idr;
        $this->feePercent = (float) $gw->fee_percent;
        $this->isActive = (bool) $gw->is_active;
        $this->isDefault = (bool) $gw->is_default;

        // SECURITY: Never send decrypted secrets back to the frontend!
        $this->reset(['apiEndpoint', 'apiKey', 'serverKey', 'secretKey', 'signatureSecret', 'staticQrisPayload', 'qrisImageUrl']);
    }

    public function saveGateway(PaymentGatewayManager $manager, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $gw = PaymentGateway::query()->findOrFail($this->editingId);

        $existing = $gw->getCredentials();
        $merged = array_filter([
            'api_endpoint' => trim($this->apiEndpoint) ?: ($existing['api_endpoint'] ?? null),
            'api_key' => trim($this->apiKey) ?: ($existing['api_key'] ?? null),
            'server_key' => trim($this->serverKey) ?: ($existing['server_key'] ?? null),
            'secret_key' => trim($this->secretKey) ?: ($existing['secret_key'] ?? null),
            'signature_secret' => trim($this->signatureSecret) ?: ($existing['signature_secret'] ?? null),
            'static_qris_payload' => trim($this->staticQrisPayload) ?: ($existing['static_qris_payload'] ?? null),
            'qris_image_url' => trim($this->qrisImageUrl) ?: ($existing['qris_image_url'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        if (! empty($merged)) {
            $gw->setCredentials($merged);
        }

        if ($this->isDefault) {
            PaymentGateway::query()->whereKeyNot($gw->id)->update(['is_default' => false]);
        }

        $gw->fill([
            'environment' => $this->environment,
            'merchant_id' => trim($this->merchantId) ?: null,
            'callback_url' => url("/api/v1/webhooks/payment/{$gw->provider}"),
            'min_amount_idr' => max(500, $this->minAmountIdr),
            'max_amount_idr' => max($this->minAmountIdr, $this->maxAmountIdr),
            'fee_flat_idr' => max(0, $this->feeFlatIdr),
            'fee_percent' => max(0, $this->feePercent),
            'is_active' => $this->isActive,
            'is_default' => $this->isDefault,
        ]);

        $adapter = $manager->adapter($gw->provider);
        $gw->is_configured = $adapter->isConfigured($gw);
        if (! $gw->is_configured) {
            $gw->is_active = false;
            $gw->is_default = false;
        }
        $gw->save();

        $audit->log('payment.gateway_updated', 'payment', "Updated payment gateway {$gw->provider} (configured={$gw->is_configured}, active={$gw->is_active}).", $gw);

        $this->editingId = null;
        $this->dispatch('noc-toast', message: $gw->is_configured ? "Gateway {$gw->display_name} disimpan & terkonfigurasi." : "Gateway disimpan, namun masih berstatus NOT CONFIGURED karena kredensial wajib belum lengkap.", type: $gw->is_configured ? 'success' : 'warning');
    }

    public function render(PaymentGatewayManager $manager)
    {
        $gateways = PaymentGateway::query()->orderBy('id')->get()->map(function (PaymentGateway $gw) use ($manager) {
            $gw->live_configured = $manager->adapter($gw->provider)->isConfigured($gw);

            return $gw;
        });

        return view('livewire.settings.payment-gateways-settings', [
            'gateways' => $gateways,
            'editingGateway' => $this->editingId ? PaymentGateway::query()->find($this->editingId) : null,
        ]);
    }
}
