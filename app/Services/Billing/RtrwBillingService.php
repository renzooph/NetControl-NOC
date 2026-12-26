<?php

namespace App\Services\Billing;

use App\Models\BillingInvoice;
use App\Models\BillingPlanHistory;
use App\Models\Client;
use App\Models\CustomerSubscription;
use App\Models\Router;
use App\Models\ServicePlan;
use App\Models\User;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RtrwBillingService
{
    public function __construct(
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
    ) {}

    /**
     * Create a monthly RT/RW Net subscription (PPPoE / Static IP / Hotspot) linked to existing clients table.
     *
     * @param  array<string, mixed>  $data
     */
    public function createSubscription(Client $client, ServicePlan $plan, array $data, ?User $actor = null): CustomerSubscription
    {
        $router = isset($data['router_id'])
            ? Router::query()->find($data['router_id'])
            : ($plan->router ?? $this->routerManager->primaryRouter());

        $dueDay = max(1, min(28, (int) ($data['due_day'] ?? 10)));
        $nextDueDate = now()->day($dueDay);
        if ($nextDueDate->isPast()) {
            $nextDueDate = $nextDueDate->addMonth();
        }

        $sub = new CustomerSubscription([
            'client_id' => $client->id,
            'service_plan_id' => $plan->id,
            'router_id' => $router?->id,
            'service_type' => $data['service_type'] ?? $plan->service_type,
            'username' => $data['username'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'mac_address' => $data['mac_address'] ?? null,
            'address' => $data['address'] ?? null,
            'installation_date' => $data['installation_date'] ?? now()->toDateString(),
            'due_day' => $dueDay,
            'next_due_date' => $nextDueDate->toDateString(),
            'status' => 'active',
            'technician_notes' => $data['technician_notes'] ?? null,
        ]);

        if (! empty($data['password'])) {
            $sub->setPlainPassword((string) $data['password']);
        }

        $sub->save();

        // Sync PPPoE secret if service_type is pppoe
        if ($sub->service_type === 'pppoe' && $sub->username && $router) {
            $res = $this->routerManager->forRouter($router)->syncPppSecret($router, [
                'name' => $sub->username,
                'password' => $sub->getPlainPassword() ?: Str::random(10),
                'profile' => $plan->mikrotik_profile ?: 'default',
                'remote_address' => $sub->ip_address,
                'comment' => "noc_sub:{$sub->id}:{$client->name}",
                'disabled' => false,
            ]);

            if ($res->success && ! empty($res->payload['mikrotik_id'])) {
                $sub->forceFill(['mikrotik_secret_id' => $res->payload['mikrotik_id']])->save();
            }
        }

        BillingPlanHistory::query()->create([
            'customer_subscription_id' => $sub->id,
            'from_plan_id' => null,
            'to_plan_id' => $plan->id,
            'changed_by' => $actor?->id,
            'reason' => 'Initial subscription activation',
            'changed_at' => now()->utc(),
        ]);

        $this->audit->log(
            action: 'billing.subscription_created',
            module: 'billing',
            description: "Created {$sub->service_type} subscription for {$client->name} ({$plan->name}).",
            target: $sub,
            actor: $actor
        );

        return $sub;
    }

    public function changePlan(CustomerSubscription $sub, ServicePlan $newPlan, string $reason = '', ?User $actor = null): CustomerSubscription
    {
        $oldPlanId = $sub->service_plan_id;
        $sub->forceFill(['service_plan_id' => $newPlan->id])->save();

        BillingPlanHistory::query()->create([
            'customer_subscription_id' => $sub->id,
            'from_plan_id' => $oldPlanId,
            'to_plan_id' => $newPlan->id,
            'changed_by' => $actor?->id,
            'reason' => $reason ?: 'Plan changed by administrator',
            'changed_at' => now()->utc(),
        ]);

        if ($sub->service_type === 'pppoe' && $sub->username && $sub->router) {
            $this->routerManager->forRouter($sub->router)->syncPppSecret($sub->router, [
                'name' => $sub->username,
                'profile' => $newPlan->mikrotik_profile ?: 'default',
            ], $sub->mikrotik_secret_id);
        }

        return $sub->fresh(['plan']);
    }

    /**
     * Generate monthly invoice for a subscription (idempotent per billing_period YYYY-MM).
     */
    public function generateInvoice(CustomerSubscription $sub, ?string $period = null): BillingInvoice
    {
        $period = $period ?: now()->format('Y-m');
        $sub->loadMissing(['plan', 'client']);

        return BillingInvoice::query()->firstOrCreate(
            ['customer_subscription_id' => $sub->id, 'billing_period' => $period],
            [
                'invoice_number' => 'INV-'.str_replace('-', '', $period).'-'.str_pad((string) $sub->id, 4, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(3)),
                'client_id' => $sub->client_id,
                'service_plan_id' => $sub->service_plan_id,
                'amount_idr' => (int) $sub->plan->price_idr,
                'discount_idr' => 0,
                'total_idr' => (int) $sub->plan->price_idr,
                'paid_amount_idr' => 0,
                'due_date' => $sub->next_due_date ?? now()->day(min(28, $sub->due_day))->toDateString(),
                'status' => 'unpaid',
            ]
        );
    }

    /**
     * Record invoice payment and automatically reactivate isolated subscription.
     */
    public function markInvoicePaid(BillingInvoice $invoice, string $paymentMethod = 'cash', ?User $actor = null, ?string $notes = null): BillingInvoice
    {
        DB::transaction(function () use ($invoice, $paymentMethod, $actor, $notes) {
            $invoice->forceFill([
                'paid_amount_idr' => $invoice->total_idr,
                'status' => 'paid',
                'paid_at' => now()->utc(),
                'payment_method' => $paymentMethod,
                'recorded_by' => $actor?->id,
                'notes' => $notes,
            ])->save();

            $sub = $invoice->subscription;
            if ($sub) {
                $nextDue = ($sub->next_due_date ?? now())->copy()->addMonth();
                $sub->forceFill(['next_due_date' => $nextDue->toDateString()])->save();

                if ($sub->status === 'isolated') {
                    $this->reactivateSubscription($sub, $actor);
                }
            }
        });

        $this->audit->log(
            action: 'billing.invoice_paid',
            module: 'billing',
            description: "Marked invoice {$invoice->invoice_number} paid via {$paymentMethod} (Rp{$invoice->total_idr}).",
            target: $invoice,
            actor: $actor
        );

        return $invoice->fresh();
    }

    /**
     * Isolate overdue customer on router (disables PPPoE secret or suspends Static IP).
     */
    public function isolateSubscription(CustomerSubscription $sub, ?User $actor = null): array
    {
        $router = $sub->router ?? $this->routerManager->primaryRouter();
        $message = 'Subscription isolated.';

        if ($router) {
            $provider = $this->routerManager->forRouter($router);
            if ($sub->service_type === 'pppoe' && $sub->mikrotik_secret_id) {
                $res = $provider->setPppSecretDisabled($router, $sub->mikrotik_secret_id, true);
                $message = $res->message;
            } elseif ($sub->service_type === 'static_ip' && $sub->ip_address) {
                $res = $provider->suspendAddresses($router, 'sub-'.$sub->id, [$sub->ip_address]);
                $message = $res->message;
            }
        }

        $sub->forceFill([
            'status' => 'isolated',
            'isolated_at' => now()->utc(),
        ])->save();

        $this->audit->log(
            action: 'billing.subscription_isolated',
            module: 'billing',
            description: "Isolated subscription #{$sub->id} ({$sub->username}): {$message}",
            target: $sub,
            actor: $actor
        );

        return ['success' => true, 'message' => $message];
    }

    public function reactivateSubscription(CustomerSubscription $sub, ?User $actor = null): array
    {
        $router = $sub->router ?? $this->routerManager->primaryRouter();
        $message = 'Subscription reactivated.';

        if ($router) {
            $provider = $this->routerManager->forRouter($router);
            if ($sub->service_type === 'pppoe' && $sub->mikrotik_secret_id) {
                $res = $provider->setPppSecretDisabled($router, $sub->mikrotik_secret_id, false);
                $message = $res->message;
            } elseif ($sub->service_type === 'static_ip' && $sub->ip_address) {
                $res = $provider->restoreAddresses($router, 'sub-'.$sub->id, [$sub->ip_address]);
                $message = $res->message;
            }
        }

        $sub->forceFill([
            'status' => 'active',
            'isolated_at' => null,
        ])->save();

        $this->audit->log(
            action: 'billing.subscription_reactivated',
            module: 'billing',
            description: "Reactivated subscription #{$sub->id} ({$sub->username}): {$message}",
            target: $sub,
            actor: $actor
        );

        return ['success' => true, 'message' => $message];
    }

    /**
     * Automated overdue invoice scan & isolation (run daily via scheduler).
     */
    public function enforceOverdueIsolations(): array
    {
        $overdueInvoices = BillingInvoice::query()
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereDate('due_date', '<', now()->toDateString())
            ->with('subscription')
            ->get();

        $isolated = 0;
        foreach ($overdueInvoices as $inv) {
            $inv->forceFill(['status' => 'overdue'])->save();
            if ($inv->subscription && $inv->subscription->status === 'active') {
                $this->isolateSubscription($inv->subscription);
                $isolated++;
            }
        }

        return ['overdue_marked' => $overdueInvoices->count(), 'isolated' => $isolated];
    }
}
