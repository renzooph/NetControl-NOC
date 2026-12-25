<?php

namespace App\Domain\Bandwidth;

use App\Models\BandwidthAssignment;
use App\Models\BandwidthPolicy;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\Router;

class BandwidthPreviewGenerator
{
    /**
     * Validates non-overlapping targets and builds exact RouterOS v7 Simple Queue
     * payload & CLI preview for per-user (grouped multi-device) or per-device shaping.
     *
     * @return array{
     *     valid: bool,
     *     errors: array<int, string>,
     *     warnings: array<int, string>,
     *     queue_name: string,
     *     targets: array<int, string>,
     *     rest_payload: array<string, mixed>,
     *     cli_preview: string
     * }
     */
    public function generate(
        BandwidthPolicy $policy,
        Router $router,
        ?Client $client = null,
        ?ClientDevice $device = null,
        ?int $ignoreAssignmentId = null
    ): array {
        $errors = [];
        $warnings = [];
        $targets = [];

        if ($policy->scope === 'global') {
            $queueName = 'nc-global-parent';
            $lanPrefix = preg_replace('/\.\d+$/', '.0/24', $router->lan_ip ?: '192.168.88.1');
            $targets = [$lanPrefix];
        } elseif ($policy->scope === 'per_user' && $client) {
            $queueName = 'nc-user-'.$client->slug;
            $targets = $client->devices()
                ->whereNotNull('ip_address')
                ->pluck('ip_address')
                ->map(fn ($ip) => str_contains($ip, '/') ? $ip : "{$ip}/32")
                ->values()
                ->all();

            if (empty($targets)) {
                $errors[] = "Client [{$client->name}] has no devices with assigned IP addresses.";
            }
        } elseif ($policy->scope === 'per_device' && $device) {
            $queueName = 'nc-dev-'.\Illuminate\Support\Str::slug($device->name).'-'.$device->id;
            if (! $device->ip_address) {
                $errors[] = "Device [{$device->name}] does not have an IP address yet.";
            } else {
                $targets = [str_contains($device->ip_address, '/') ? $device->ip_address : "{$device->ip_address}/32"];
            }
        } else {
            $queueName = 'nc-policy-'.$policy->slug;
            $errors[] = 'Policy scope requires a matching client or device target.';
        }

        // Validate against overlapping targets on active assignments of the same scope
        if (! empty($targets) && $policy->scope !== 'global') {
            $existingAssignments = BandwidthAssignment::query()
                ->where('router_id', $router->id)
                ->where('is_active', true)
                ->when($ignoreAssignmentId, fn ($q) => $q->where('id', '!=', $ignoreAssignmentId))
                ->with('policy')
                ->get();

            foreach ($existingAssignments as $existing) {
                if ($existing->policy?->scope === 'global') {
                    continue;
                }
                $overlap = array_intersect($targets, $existing->target_addresses ?? []);
                if (! empty($overlap)) {
                    $errors[] = 'Target IP conflict: '.implode(', ', $overlap)." is already managed by queue [{$existing->router_queue_name}].";
                }
            }
        }

        // Validate min guaranteed <= max limit
        if ($policy->min_download_kbps && $policy->min_download_kbps > $policy->download_limit_kbps) {
            $errors[] = 'Minimum guaranteed download cannot exceed maximum download limit.';
        }
        if ($policy->min_upload_kbps && $policy->min_upload_kbps > $policy->upload_limit_kbps) {
            $errors[] = 'Minimum guaranteed upload cannot exceed maximum upload limit.';
        }

        // Technical advisory warnings (Section 5 Module D)
        $warnings[] = 'FastTrack Notice: RouterOS ip/firewall/filter fasttrack-connection rules bypass Simple Queues and Queue Trees. Disable or exclude queued LAN subnets from FastTrack before production enforcement.';
        if ($policy->scope === 'per_user' && count($targets) > 1) {
            $warnings[] = 'Per-User Fairness: All '.count($targets).' device IPs for this user share a single parent Simple Queue so one person with multiple devices cannot bypass their fair share.';
        }
        if (config('netcontrol.isp.upload_mbps') === null) {
            $warnings[] = 'ISP Upload Capacity has not been measured yet. Confirm actual upload speed before tightening global upload parent ceilings.';
        }

        $ulMax = $this->formatRouterOsRate($policy->upload_limit_kbps);
        $dlMax = $this->formatRouterOsRate($policy->download_limit_kbps);
        $maxLimit = "{$ulMax}/{$dlMax}";

        $limitAt = null;
        if ($policy->min_upload_kbps && $policy->min_download_kbps) {
            $limitAt = $this->formatRouterOsRate($policy->min_upload_kbps).'/'.$this->formatRouterOsRate($policy->min_download_kbps);
        }

        $parent = $policy->scope === 'global' ? 'none' : 'nc-global-parent';
        $priorityStr = "{$policy->priority}/{$policy->priority}";
        $targetStr = implode(',', $targets);

        $restPayload = array_filter([
            'name' => $queueName,
            'target' => $targetStr,
            'max-limit' => $maxLimit,
            'limit-at' => $limitAt,
            'priority' => $priorityStr,
            'parent' => $parent,
            'comment' => "NetControl NOC | Policy: {$policy->name}",
        ], fn ($v) => $v !== null);

        $cliParts = [
            '/queue/simple/add',
            "name={$queueName}",
            "target={$targetStr}",
            "max-limit={$maxLimit}",
        ];
        if ($limitAt) {
            $cliParts[] = "limit-at={$limitAt}";
        }
        $cliParts[] = "priority={$priorityStr}";
        if ($parent !== 'none') {
            $cliParts[] = "parent={$parent}";
        }
        $cliParts[] = "comment=\"NetControl NOC: {$policy->name}\"";

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'queue_name' => $queueName,
            'targets' => $targets,
            'rest_payload' => $restPayload,
            'cli_preview' => implode(' ', $cliParts),
        ];
    }

    protected function formatRouterOsRate(int $kbps): string
    {
        if ($kbps >= 1000 && $kbps % 1000 === 0) {
            return ($kbps / 1000).'M';
        }

        return $kbps.'k';
    }
}
