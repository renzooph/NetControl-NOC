<?php

namespace App\Livewire\Bandwidth;

use App\Domain\Bandwidth\BandwidthPreviewGenerator;
use App\Models\BandwidthAssignment;
use App\Models\BandwidthPolicy;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\ConfigurationChange;
use App\Models\RemoteAction;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Bandwidth Management')]
class BandwidthManager extends Component
{
    // Policy modal
    public bool $showPolicyModal = false;

    public ?int $editingPolicyId = null;

    public string $name = '';

    public string $scope = 'per_user';

    public string $policyType = 'fair_usage';

    public int $downloadMbps = 30;

    public int $uploadMbps = 10;

    public ?int $minDownloadMbps = null;

    public ?int $minUploadMbps = null;

    public int $priority = 5;

    public string $queueStrategy = 'parent_child_queue';

    public bool $scheduleEnabled = false;

    public string $scheduleStartTime = '18:00';

    public string $scheduleEndTime = '23:30';

    public string $description = '';

    // Assignment & Preview workflow
    public bool $showAssignModal = false;

    public ?int $assignPolicyId = null;

    public ?int $assignClientId = null;

    public ?int $assignDeviceId = null;

    public ?array $previewResult = null;

    // Inline ISP Capacity editor modal
    public bool $showIspModal = false;

    public string $ispName = '';

    public float $ispDownloadMbps = 100;

    public string $ispUploadMbps = '';

    public int $parentQueueRatio = 95;

    public function openIspModal(\App\Services\Settings\NetworkSettingsService $settings): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $this->ispName = $settings->ispName();
        $this->ispDownloadMbps = $settings->ispDownloadMbps();
        $this->ispUploadMbps = $settings->ispUploadMbps() !== null ? (string) $settings->ispUploadMbps() : '';
        $this->parentQueueRatio = $settings->parentQueueRatioPercent();
        $this->showIspModal = true;
    }

    public function saveIspCapacity(\App\Services\Settings\NetworkSettingsService $settings, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $data = $this->validate([
            'ispName' => ['required', 'string', 'max:100'],
            'ispDownloadMbps' => ['required', 'numeric', 'min:1', 'max:100000'],
            'ispUploadMbps' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'parentQueueRatio' => ['required', 'integer', 'min:50', 'max:100'],
        ]);

        $upload = ($data['ispUploadMbps'] !== null && $data['ispUploadMbps'] !== '') ? (float) $data['ispUploadMbps'] : null;
        $settings->updateIspCapacity(
            $data['ispName'],
            (float) $data['ispDownloadMbps'],
            $upload,
            (int) $data['parentQueueRatio'],
            auth()->id()
        );

        $audit->log('bandwidth.isp_capacity_updated', 'bandwidth', "Updated ISP capacity ({$data['ispName']}: {$data['ispDownloadMbps']}M DL / ".($upload ? "{$upload}M UL" : 'Unmeasured').", parent ratio {$data['parentQueueRatio']}%).");
        $this->showIspModal = false;
        $this->dispatch('noc-toast', message: 'ISP capacity & parent queue ceiling updated.', type: 'success');
    }

    public function openCreatePolicy(): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $this->reset(['editingPolicyId', 'name', 'minDownloadMbps', 'minUploadMbps', 'description']);
        $this->scope = 'per_user';
        $this->policyType = 'fair_usage';
        $this->downloadMbps = 30;
        $this->uploadMbps = 10;
        $this->priority = 5;
        $this->queueStrategy = 'parent_child_queue';
        $this->scheduleEnabled = false;
        $this->showPolicyModal = true;
    }

    public function openEditPolicy(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $p = BandwidthPolicy::query()->findOrFail($id);
        $this->editingPolicyId = $p->id;
        $this->name = $p->name;
        $this->scope = $p->scope;
        $this->policyType = $p->policy_type;
        $this->downloadMbps = max(1, (int) round($p->download_limit_kbps / 1000));
        $this->uploadMbps = max(1, (int) round($p->upload_limit_kbps / 1000));
        $this->minDownloadMbps = $p->min_download_kbps ? (int) round($p->min_download_kbps / 1000) : null;
        $this->minUploadMbps = $p->min_upload_kbps ? (int) round($p->min_upload_kbps / 1000) : null;
        $this->priority = $p->priority;
        $this->queueStrategy = $p->queue_strategy;
        $this->scheduleEnabled = $p->schedule_enabled;
        $this->scheduleStartTime = $p->schedule_start_time ?: '18:00';
        $this->scheduleEndTime = $p->schedule_end_time ?: '23:30';
        $this->description = (string) $p->description;
        $this->showPolicyModal = true;
    }

    public function savePolicy(AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['required', 'in:global,per_user,per_device'],
            'policyType' => ['required', 'in:fair_usage,max_bandwidth,guaranteed,priority,scheduled,boost'],
            'downloadMbps' => ['required', 'integer', 'min:1', 'max:1000'],
            'uploadMbps' => ['required', 'integer', 'min:1', 'max:1000'],
            'minDownloadMbps' => ['nullable', 'integer', 'min:1', 'lte:downloadMbps'],
            'minUploadMbps' => ['nullable', 'integer', 'min:1', 'lte:uploadMbps'],
            'priority' => ['required', 'integer', 'min:1', 'max:8'],
            'queueStrategy' => ['required', 'in:simple_queue,queue_tree_pcq,parent_child_queue'],
            'scheduleEnabled' => ['boolean'],
            'scheduleStartTime' => ['nullable', 'string', 'max:10'],
            'scheduleEndTime' => ['nullable', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $attrs = [
            'name' => $data['name'],
            'scope' => $data['scope'],
            'policy_type' => $data['policyType'],
            'download_limit_kbps' => $data['downloadMbps'] * 1000,
            'upload_limit_kbps' => $data['uploadMbps'] * 1000,
            'min_download_kbps' => $data['minDownloadMbps'] ? $data['minDownloadMbps'] * 1000 : null,
            'min_upload_kbps' => $data['minUploadMbps'] ? $data['minUploadMbps'] * 1000 : null,
            'priority' => $data['priority'],
            'queue_strategy' => $data['queueStrategy'],
            'schedule_enabled' => $data['scheduleEnabled'],
            'schedule_start_time' => $data['scheduleEnabled'] ? $data['scheduleStartTime'] : null,
            'schedule_end_time' => $data['scheduleEnabled'] ? $data['scheduleEndTime'] : null,
            'boost_expires_at' => $data['policyType'] === 'boost' ? now()->utc()->addHours(2) : null,
            'is_active' => true,
            'description' => $data['description'] ?: null,
        ];

        if ($this->editingPolicyId) {
            $policy = BandwidthPolicy::query()->findOrFail($this->editingPolicyId);
            $policy->update($attrs);
            $audit->log('bandwidth.policy_updated', 'bandwidth', "Updated bandwidth policy [{$policy->name}].", $policy, null, $attrs);
            $msg = "Policy [{$policy->name}] updated.";
        } else {
            $slug = Str::slug($data['name']);
            if (BandwidthPolicy::query()->where('slug', $slug)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $attrs['slug'] = $slug;
            $policy = BandwidthPolicy::query()->create($attrs);
            $audit->log('bandwidth.policy_created', 'bandwidth', "Created bandwidth policy [{$policy->name}].", $policy, null, $attrs);
            $msg = "Policy [{$policy->name}] created.";
        }

        $this->showPolicyModal = false;
        $this->dispatch('noc-toast', message: $msg, type: 'success');
    }

    public function openAssignModal(?int $policyId = null): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $this->assignPolicyId = $policyId ?? BandwidthPolicy::query()->where('scope', '!=', 'global')->value('id');
        $this->assignClientId = null;
        $this->assignDeviceId = null;
        $this->previewResult = null;
        $this->showAssignModal = true;
    }

    public function generatePreview(BandwidthPreviewGenerator $generator, RouterProviderManager $providers): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $policy = BandwidthPolicy::query()->findOrFail($this->assignPolicyId);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $client = $policy->scope === 'per_user' && $this->assignClientId ? Client::query()->find($this->assignClientId) : null;
        $device = $policy->scope === 'per_device' && $this->assignDeviceId ? ClientDevice::query()->find($this->assignDeviceId) : null;

        $this->previewResult = $generator->generate($policy, $router, $client, $device);
    }

    public function applyAssignment(
        BandwidthPreviewGenerator $generator,
        RouterProviderManager $providers,
        AuditLogger $audit
    ): void {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $policy = BandwidthPolicy::query()->findOrFail($this->assignPolicyId);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $client = $policy->scope === 'per_user' && $this->assignClientId ? Client::query()->find($this->assignClientId) : null;
        $device = $policy->scope === 'per_device' && $this->assignDeviceId ? ClientDevice::query()->find($this->assignDeviceId) : null;

        $preview = $generator->generate($policy, $router, $client, $device);
        $this->previewResult = $preview;

        if (! $preview['valid']) {
            $this->dispatch('noc-toast', message: 'Validation failed: '.implode(' ', $preview['errors']), type: 'error');

            return;
        }

        $provider = $providers->forRouter($router);
        $result = $provider->applyQueue($router, $preview['rest_payload']);

        $assignment = BandwidthAssignment::query()->create([
            'bandwidth_policy_id' => $policy->id,
            'router_id' => $router->id,
            'client_id' => $client?->id,
            'client_device_id' => $device?->id,
            'target_addresses' => $preview['targets'],
            'router_queue_name' => $preview['queue_name'],
            'sync_status' => $result->isSimulated ? 'simulated' : ($result->success ? 'applied' : 'failed'),
            'preview_config' => $preview['cli_preview'],
            'is_active' => $result->success,
            'applied_at' => now()->utc(),
            'last_error' => $result->success ? null : $result->message,
        ]);

        RemoteAction::query()->create([
            'router_id' => $router->id,
            'user_id' => auth()->id(),
            'action_type' => 'apply_queue',
            'status' => $result->status,
            'requires_confirmation' => false,
            'parameters' => $preview['rest_payload'],
            'preview_payload' => $preview['cli_preview'],
            'verification_status' => $result->verificationStatus,
            'verification_notes' => $result->verificationNotes,
            'is_simulated' => $result->isSimulated,
            'executed_at' => now()->utc(),
            'completed_at' => now()->utc(),
        ]);

        ConfigurationChange::query()->create([
            'router_id' => $router->id,
            'user_id' => auth()->id(),
            'change_type' => 'bandwidth_queue_apply',
            'summary' => "Applied bandwidth policy [{$policy->name}] -> queue [{$preview['queue_name']}]",
            'after_state' => $preview['rest_payload'],
            'applied_via' => $result->isSimulated ? 'simulation' : 'dashboard',
            'status' => $result->isSimulated ? 'simulated' : ($result->success ? 'applied' : 'failed'),
            'applied_at' => now()->utc(),
        ]);

        $audit->log('bandwidth.queue_applied', 'bandwidth', "Applied queue [{$preview['queue_name']}] ({$result->status}).", $assignment, null, $preview['rest_payload']);

        $this->showAssignModal = false;
        $this->dispatch('noc-toast', message: $result->message, type: $result->success ? 'success' : 'error');
    }

    public function removeAssignment(int $id, RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $assignment = BandwidthAssignment::query()->with('router')->findOrFail($id);
        $queueName = (string) $assignment->router_queue_name;

        if ($assignment->router) {
            $providers->forRouter($assignment->router)->removeQueue($assignment->router, $queueName);
        }

        $assignment->delete();
        $audit->log('bandwidth.queue_removed', 'bandwidth', "Removed bandwidth queue assignment [{$queueName}].");
        $this->dispatch('noc-toast', message: "Removed queue assignment [{$queueName}].", type: 'warning');
    }

    public function render(\App\Services\Settings\NetworkSettingsService $settings)
    {
        return view('livewire.bandwidth.bandwidth-manager', [
            'policies' => BandwidthPolicy::query()->withCount('assignments')->orderBy('scope')->orderBy('priority')->get(),
            'assignments' => BandwidthAssignment::query()->with(['policy', 'client', 'device'])->latest()->get(),
            'clients' => Client::query()->withCount('devices')->orderBy('name')->get(),
            'devices' => ClientDevice::query()->with('client')->whereNotNull('ip_address')->orderBy('name')->get(),
            'selectedPolicy' => $this->assignPolicyId ? BandwidthPolicy::query()->find($this->assignPolicyId) : null,
            'currentIspName' => $settings->ispName(),
            'currentIspDownloadMbps' => $settings->ispDownloadMbps(),
            'currentIspUploadMbps' => $settings->ispUploadMbps(),
            'currentParentRatio' => $settings->parentQueueRatioPercent(),
            'recommendedParentDl' => $settings->recommendedParentDownloadMbps(),
            'recommendedParentUl' => $settings->recommendedParentUploadMbps(),
        ]);
    }
}
