<?php

namespace App\Livewire\Settings;

use App\Models\PaymentGateway;
use App\Services\Payment\Clients\MeldaPayApiClient;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Security\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Payment Gateways (QRIS)')]
class PaymentGatewaysSettings extends Component
{
    public string $activeGatewayProvider = 'manual_qris';

    public string $meldapayBaseUrl = 'https://meldapay.com';

    public string $meldapayApiKey = '';

    public string $meldapayWebhookSecret = '';

    public ?array $meldapayBalanceResult = null;

    public ?string $meldapayBalanceError = null;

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

    public function mount(MeldaPayApiClient $meldaPay, PaymentGatewayManager $manager): void
    {
        $this->ensureMeldaPayRecord($meldaPay);
        $this->meldapayBaseUrl = $meldaPay->baseUrl();

        $default = $manager->resolveDefaultGateway(allowSandboxFallback: false);
        if ($default) {
            $this->activeGatewayProvider = $default->provider;
        }
    }

    public function saveActiveGateway(PaymentGatewayManager $manager, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        $gw = PaymentGateway::query()->where('provider', $this->activeGatewayProvider)->first();
        if (! $gw) {
            $this->dispatch('noc-toast', message: 'Gateway tidak ditemukan.', type: 'error');

            return;
        }

        if (! $manager->adapter($gw->provider)->isConfigured($gw)) {
            $this->dispatch('noc-toast', message: "Gateway {$gw->display_name} belum dikonfigurasi. Lengkapi kredensialnya terlebih dahulu.", type: 'warning');

            return;
        }

        PaymentGateway::query()->whereKeyNot($gw->id)->update(['is_default' => false]);
        $gw->forceFill([
            'is_active' => true,
            'is_default' => true,
            'is_configured' => true,
        ])->save();

        $audit->log('payment.active_gateway_changed', 'payment', "Switched active default payment gateway to {$gw->provider}.", $gw);
        $this->dispatch('noc-toast', message: "Active Payment Gateway berhasil diubah ke {$gw->display_name}.", type: 'success');
    }

    public function saveMeldaPayConfig(MeldaPayApiClient $meldaPay, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        $this->validate([
            'meldapayBaseUrl' => ['required', 'url', 'max:255'],
            'meldapayApiKey' => ['nullable', 'string', 'max:255'],
            'meldapayWebhookSecret' => ['nullable', 'string', 'max:255'],
        ]);

        $gw = $meldaPay->saveSettings([
            'base_url' => $this->meldapayBaseUrl,
            'api_key' => $this->meldapayApiKey,
            'webhook_secret' => $this->meldapayWebhookSecret,
        ], auth()->id());

        // Clear sensitive inputs immediately after saving
        $this->reset(['meldapayApiKey', 'meldapayWebhookSecret', 'meldapayBalanceError']);

        $audit->log('payment.meldapay_updated', 'payment', "Updated MeldaPay configuration (configured={$gw->is_configured}, env={$gw->environment}).", $gw);

        $this->dispatch('noc-toast', message: $gw->is_configured
            ? 'Konfigurasi MeldaPay tersimpan terenkripsi & siap digunakan.'
            : 'Base URL disimpan. Masukkan MeldaPay API Key agar gateway aktif.', type: $gw->is_configured ? 'success' : 'warning');
    }

    public function testMeldaPayBalance(MeldaPayApiClient $meldaPay): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        $this->meldapayBalanceResult = null;
        $this->meldapayBalanceError = null;

        $gw = PaymentGateway::query()->where('provider', 'meldapay')->first();
        $res = $meldaPay->getBalance($gw);

        if (! $res['success']) {
            $this->meldapayBalanceError = (string) ($res['error'] ?? 'Gagal terhubung ke MeldaPay.');
            $this->dispatch('noc-toast', message: $this->meldapayBalanceError, type: 'error');

            return;
        }

        $this->meldapayBalanceResult = $res;
        $this->dispatch('noc-toast', message: 'Koneksi MeldaPay berhasil! Saldo berhasil dimuat.', type: 'success');
    }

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
        if ($gw->provider === 'meldapay') {
            $this->apiEndpoint = app(MeldaPayApiClient::class)->baseUrl($gw);
        }
    }

    public function saveGateway(PaymentGatewayManager $manager, MeldaPayApiClient $meldaPay, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $gw = PaymentGateway::query()->findOrFail($this->editingId);

        if ($gw->provider === 'meldapay') {
            $meldaPay->saveSettings([
                'base_url' => trim($this->apiEndpoint) ?: $meldaPay->baseUrl($gw),
                'api_key' => $this->apiKey,
                'webhook_secret' => $this->signatureSecret,
            ], auth()->id());
            $gw->refresh();
        } else {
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
        }

        if ($this->isDefault) {
            PaymentGateway::query()->whereKeyNot($gw->id)->update(['is_default' => false]);
        }

        $callbackUrl = $gw->provider === 'meldapay'
            ? $meldaPay->webhookUrl()
            : url("/api/v1/webhooks/payment/{$gw->provider}");

        $gw->fill([
            'environment' => $this->environment,
            'merchant_id' => trim($this->merchantId) ?: null,
            'callback_url' => $callbackUrl,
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

        if ($gw->is_default) {
            $this->activeGatewayProvider = $gw->provider;
        }

        $audit->log('payment.gateway_updated', 'payment', "Updated payment gateway {$gw->provider} (configured={$gw->is_configured}, active={$gw->is_active}).", $gw);

        $this->editingId = null;
        $this->dispatch('noc-toast', message: $gw->is_configured ? "Gateway {$gw->display_name} disimpan & terkonfigurasi." : 'Gateway disimpan, namun masih berstatus NOT CONFIGURED karena kredensial wajib belum lengkap.', type: $gw->is_configured ? 'success' : 'warning');
    }

    protected function ensureMeldaPayRecord(MeldaPayApiClient $meldaPay): void
    {
        PaymentGateway::query()->firstOrCreate(
            ['provider' => 'meldapay'],
            [
                'display_name' => 'MeldaPay (QRIS Otomatis)',
                'environment' => $meldaPay->isSandboxKey() ? 'sandbox' : 'production',
                'callback_url' => $meldaPay->webhookUrl(),
                'min_amount_idr' => MeldaPayApiClient::MIN_AMOUNT_IDR,
                'max_amount_idr' => MeldaPayApiClient::MAX_AMOUNT_IDR,
                'fee_flat_idr' => 0,
                'fee_percent' => 0,
                'is_active' => false,
                'is_default' => false,
                'is_configured' => $meldaPay->isConfigured(),
                'config_notes' => 'QRIS otomatis via MeldaPay (https://meldapay.com). Mendukung API Key production & sandbox (SBX_).',
            ]
        );
    }

    public function render(PaymentGatewayManager $manager, MeldaPayApiClient $meldaPay)
    {
        $this->ensureMeldaPayRecord($meldaPay);

        $gateways = PaymentGateway::query()->orderBy('id')->get()->map(function (PaymentGateway $gw) use ($manager) {
            $gw->live_configured = $manager->adapter($gw->provider)->isConfigured($gw);

            return $gw;
        });

        $meldapayGateway = $gateways->firstWhere('provider', 'meldapay');

        return view('livewire.settings.payment-gateways-settings', [
            'gateways' => $gateways,
            'editingGateway' => $this->editingId ? PaymentGateway::query()->find($this->editingId) : null,
            'meldapayGateway' => $meldapayGateway,
            'meldapayHasApiKey' => $meldaPay->apiKey($meldapayGateway) !== '',
            'meldapayHasWebhookSecret' => $meldaPay->webhookSecret($meldapayGateway) !== '',
            'meldapayIsSandbox' => $meldaPay->isSandboxKey($meldapayGateway),
            'meldapayWebhookUrl' => $meldaPay->webhookUrl(),
        ]);
    }
}
