<?php

namespace App\Services\Payment;

use App\Domain\Payment\Contracts\PaymentGatewayInterface;
use App\Models\PaymentGateway;
use App\Services\Payment\Adapters\DigitalPediaGatewayAdapter;
use App\Services\Payment\Adapters\DokuGatewayAdapter;
use App\Services\Payment\Adapters\DuitkuGatewayAdapter;
use App\Services\Payment\Adapters\GenericQrisGatewayAdapter;
use App\Services\Payment\Adapters\ManualQrisGatewayAdapter;
use App\Services\Payment\Adapters\MeldaPayGatewayAdapter;
use App\Services\Payment\Adapters\MidtransGatewayAdapter;
use App\Services\Payment\Adapters\PixpayzGatewayAdapter;
use App\Services\Payment\Adapters\SandboxGatewayAdapter;
use App\Services\Payment\Adapters\TripayGatewayAdapter;
use InvalidArgumentException;

class PaymentGatewayManager
{
    /** @var array<string, PaymentGatewayInterface> */
    protected array $adapters;

    public function __construct(
        MeldaPayGatewayAdapter $meldapay,
        DuitkuGatewayAdapter $duitku,
        DokuGatewayAdapter $doku,
        MidtransGatewayAdapter $midtrans,
        TripayGatewayAdapter $tripay,
        PixpayzGatewayAdapter $pixpayz,
        DigitalPediaGatewayAdapter $digitalpedia,
        GenericQrisGatewayAdapter $genericQris,
        ManualQrisGatewayAdapter $manualQris,
        SandboxGatewayAdapter $sandbox,
    ) {
        $this->adapters = [
            'meldapay' => $meldapay,
            'duitku' => $duitku,
            'doku' => $doku,
            'midtrans' => $midtrans,
            'tripay' => $tripay,
            'pixpayz' => $pixpayz,
            'digitalpedia' => $digitalpedia,
            'generic_qris' => $genericQris,
            'manual_qris' => $manualQris,
            'sandbox' => $sandbox,
        ];
    }

    public function adapter(string $provider): PaymentGatewayInterface
    {
        if (! isset($this->adapters[$provider])) {
            throw new InvalidArgumentException("Unsupported payment gateway provider: {$provider}");
        }

        return $this->adapters[$provider];
    }

    public function resolveDefaultGateway(bool $allowSandboxFallback = false): ?PaymentGateway
    {
        $default = PaymentGateway::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->first();

        if ($default && $this->adapter($default->provider)->isConfigured($default)) {
            return $default;
        }

        $active = PaymentGateway::query()
            ->where('is_active', true)
            ->when(! $allowSandboxFallback, fn ($q) => $q->where('provider', '!=', 'sandbox'))
            ->get()
            ->first(fn (PaymentGateway $gw) => $this->adapter($gw->provider)->isConfigured($gw));

        if ($active) {
            return $active;
        }

        if ($allowSandboxFallback) {
            return PaymentGateway::query()->where('provider', 'sandbox')->first();
        }

        return null;
    }

    /** @return array<string, PaymentGatewayInterface> */
    public function allAdapters(): array
    {
        return $this->adapters;
    }
}
