<?php

namespace App\Livewire\Billing;

use App\Models\BillingInvoice;
use App\Models\Client;
use App\Models\CustomerSubscription;
use App\Models\Router;
use App\Models\ServicePlan;
use App\Services\Billing\RtrwBillingService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Billing & Pelanggan RT/RW Net')]
class BillingManager extends Component
{
    public string $tab = 'subscriptions'; // subscriptions, invoices, plans

    // New subscription modal
    public bool $showSubModal = false;

    public ?int $clientId = null;

    public string $newClientName = '';

    public string $newClientPhone = '';

    public ?int $planId = null;

    public ?int $routerId = null;

    public string $serviceType = 'pppoe';

    public string $username = '';

    public string $password = '';

    public string $ipAddress = '';

    public string $macAddress = '';

    public string $address = '';

    public int $dueDay = 10;

    public string $technicianNotes = '';

    // New service plan
    public string $planName = '';

    public string $planCode = '';

    public string $planServiceType = 'pppoe';

    public int $planPriceIdr = 150000;

    public int $planDownloadKbps = 10000;

    public int $planUploadKbps = 5000;

    public string $planMikrotikProfile = '';

    public function mount(): void
    {
        $this->planId = ServicePlan::query()->value('id');
        $this->routerId = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
    }

    public function createSubscription(RtrwBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);

        $this->validate([
            'planId' => ['required', 'integer', 'exists:service_plans,id'],
            'serviceType' => ['required', 'in:pppoe,static_ip,hotspot'],
            'dueDay' => ['required', 'integer', 'min:1', 'max:28'],
        ]);

        $client = $this->clientId
            ? Client::query()->findOrFail($this->clientId)
            : Client::query()->create([
                'name' => trim($this->newClientName) ?: 'Pelanggan Baru',
                'slug' => Str::slug(($this->newClientName ?: 'pelanggan').'-'.Str::random(4)),
                'phone' => trim($this->newClientPhone) ?: null,
                'status' => 'active',
            ]);

        $plan = ServicePlan::query()->findOrFail($this->planId);
        $sub = $billing->createSubscription($client, $plan, [
            'router_id' => $this->routerId,
            'service_type' => $this->serviceType,
            'username' => trim($this->username) ?: null,
            'password' => trim($this->password) ?: null,
            'ip_address' => trim($this->ipAddress) ?: null,
            'mac_address' => trim($this->macAddress) ?: null,
            'address' => trim($this->address) ?: null,
            'due_day' => $this->dueDay,
            'technician_notes' => trim($this->technicianNotes) ?: null,
        ], auth()->user());

        $billing->generateInvoice($sub);

        $this->reset(['showSubModal', 'clientId', 'newClientName', 'newClientPhone', 'username', 'password', 'ipAddress', 'macAddress', 'address', 'technicianNotes']);
        $this->dispatch('noc-toast', message: 'Langganan bulanan & tagihan bulan ini berhasil dibuat.', type: 'success');
    }

    public function createPlan(): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $this->validate([
            'planName' => ['required', 'string', 'max:120'],
            'planCode' => ['required', 'string', 'max:64', 'unique:service_plans,code'],
            'planPriceIdr' => ['required', 'integer', 'min:10000'],
        ]);

        ServicePlan::query()->create([
            'router_id' => $this->routerId,
            'name' => trim($this->planName),
            'code' => strtoupper(trim($this->planCode)),
            'service_type' => $this->planServiceType,
            'price_idr' => $this->planPriceIdr,
            'download_kbps' => $this->planDownloadKbps,
            'upload_kbps' => $this->planUploadKbps,
            'mikrotik_profile' => trim($this->planMikrotikProfile) ?: Str::slug($this->planCode),
            'is_active' => true,
        ]);

        $this->reset(['planName', 'planCode', 'planMikrotikProfile']);
        $this->dispatch('noc-toast', message: 'Paket bulanan RT/RW Net ditambahkan.', type: 'success');
    }

    public function generateInvoice(int $subId, RtrwBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $sub = CustomerSubscription::query()->findOrFail($subId);
        $inv = $billing->generateInvoice($sub);
        $this->dispatch('noc-toast', message: "Invoice {$inv->invoice_number} tersedia.", type: 'success');
    }

    public function markPaid(int $invoiceId, RtrwBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $inv = BillingInvoice::query()->findOrFail($invoiceId);
        $billing->markInvoicePaid($inv, 'cash', auth()->user());
        $this->dispatch('noc-toast', message: "Invoice {$inv->invoice_number} lunas (pelanggan direaktivasi jika terisolir).", type: 'success');
    }

    public function toggleIsolate(int $subId, RtrwBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $sub = CustomerSubscription::query()->findOrFail($subId);
        if ($sub->status === 'isolated') {
            $res = $billing->reactivateSubscription($sub, auth()->user());
        } else {
            $res = $billing->isolateSubscription($sub, auth()->user());
        }
        $this->dispatch('noc-toast', message: $res['message'], type: 'info');
    }

    public function render()
    {
        return view('livewire.billing.billing-manager', [
            'subscriptions' => CustomerSubscription::query()->with(['client', 'plan', 'router'])->latest('id')->get(),
            'invoices' => BillingInvoice::query()->with(['client', 'plan', 'subscription'])->latest('id')->limit(40)->get(),
            'plans' => ServicePlan::query()->orderBy('price_idr')->get(),
            'clients' => Client::query()->orderBy('name')->get(),
            'routers' => Router::query()->orderByDesc('is_primary')->get(),
        ]);
    }
}
