<?php

namespace App\Services\QoS;

use App\Models\FamilyMember;
use App\Models\FamilyPackage;
use App\Models\Router;
use App\Models\User;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use App\Services\Settings\NetworkSettingsService;
use App\Support\Formatters;

class AntiLagQosService
{
    public function __construct(
        protected NetworkSettingsService $settings,
        protected RouterProviderManager $routers,
        protected AuditLogger $audit,
    ) {}

    /**
     * Calculate safe CAKE shaping ceiling (88%) and family bandwidth allocation health.
     */
    public function calculatePlan(?float $ispDownMbps = null, ?float $ispUpMbps = null, int $shapingRatioPercent = 88): array
    {
        $ispDown = max(10.0, $ispDownMbps ?? $this->settings->ispDownloadMbps());
        $ispUp = max(5.0, $ispUpMbps ?? ($this->settings->ispUploadMbps() ?? $ispDown));
        $ratio = max(75, min(95, $shapingRatioPercent));

        $cakeDown = round($ispDown * ($ratio / 100), 1);
        $cakeUp = round($ispUp * ($ratio / 100), 1);

        $activeMembers = FamilyMember::query()
            ->with('package')
            ->whereIn('status', ['active', 'due_soon', 'grace_period'])
            ->get();

        $totalSubscribedDown = 0.0;
        $totalSubscribedUp = 0.0;
        $totalMaxDevices = 0;

        foreach ($activeMembers as $m) {
            $totalSubscribedDown += $m->effectiveDownloadMbps();
            $totalSubscribedUp += $m->effectiveUploadMbps();
            $totalMaxDevices += (int) $m->max_devices;
        }

        $oversubRatio = $cakeDown > 0 ? round($totalSubscribedDown / $cakeDown, 2) : 0.0;

        [$healthStatus, $healthLabel, $healthColor] = match (true) {
            $oversubRatio <= 1.0 => ['excellent', 'Aman & Sangat Stabil (Zero Contention)', 'emerald'],
            $oversubRatio <= 2.0 => ['healthy', 'Optimal (Oversubscription Sehat 1:'.$oversubRatio.')', 'sky'],
            $oversubRatio <= 3.0 => ['caution', 'Padat — Pantau Jam Sibuk (1:'.$oversubRatio.')', 'amber'],
            default => ['upgrade', 'Perlu Upgrade Bandwidth ISP (1:'.$oversubRatio.')', 'rose'],
        };

        return [
            'isp_download_mbps' => $ispDown,
            'isp_upload_mbps' => $ispUp,
            'shaping_ratio_percent' => $ratio,
            'cake_download_mbps' => $cakeDown,
            'cake_upload_mbps' => $cakeUp,
            'active_families_count' => $activeMembers->count(),
            'total_max_devices' => $totalMaxDevices,
            'total_subscribed_down_mbps' => round($totalSubscribedDown, 2),
            'total_subscribed_up_mbps' => round($totalSubscribedUp, 2),
            'oversubscription_ratio' => $oversubRatio,
            'health_status' => $healthStatus,
            'health_label' => $healthLabel,
            'health_color' => $healthColor,
        ];
    }

    /**
     * Generate a clean, production-grade RouterOS v7 Anti-Bufferbloat CAKE + Per-Family Profile CLI Script.
     */
    public function generateRouterOsV7Script(
        ?Router $router = null,
        ?float $ispDownMbps = null,
        ?float $ispUpMbps = null,
        int $shapingRatioPercent = 88,
        string $diffserv = 'diffserv4'
    ): string {
        $router = $router ?? $this->routers->primaryRouter();
        $plan = $this->calculatePlan($ispDownMbps, $ispUpMbps, $shapingRatioPercent);

        $wan = $router?->wan_interface ?: 'ether1';
        $lan = $router?->lan_interface ?: 'bridge';
        $downM = Formatters::mbpsNumber($plan['cake_download_mbps']).'M';
        $upM = Formatters::mbpsNumber($plan['cake_upload_mbps']).'M';
        $diffserv = in_array($diffserv, ['diffserv4', 'besteffort'], true) ? $diffserv : 'diffserv4';

        $packages = FamilyPackage::query()->where('is_active', true)->orderBy('sort_order')->get();
        $profileLines = [];
        foreach ($packages as $pkg) {
            $rate = $pkg->routerOsRateLimit();
            $profileLines[] = "/ip hotspot user profile add name=\"{$pkg->mikrotik_profile_name}\" rate-limit=\"{$rate}\" shared-users={$pkg->default_max_devices} keepalive-timeout=2m mac-cookie-timeout=30d queue-type=trinet-fqcodel comment=\"TRINET {$pkg->name} ({$pkg->speedLabel()})\"";
        }
        $profilesBlock = implode("\n", $profileLines);

        return <<<RSC
# ==============================================================================
# TRINET — MikroTik RouterOS v7 Anti-Lag QoS (CAKE + FQ-CoDel + Family Profiles)
# Target Router : {$router?->name} ({$router?->model})
# ISP Backbone  : {$plan['isp_download_mbps']} Mbps Down / {$plan['isp_upload_mbps']} Mbps Up
# CAKE Ceiling  : {$downM} Down / {$upM} Up ({$plan['shaping_ratio_percent']}% anti-bufferbloat cap)
# ==============================================================================

# 1. PERINGATAN FASTTRACK:
#    FastTrack melewati Simple Queue / Queue Tree. Nonaktifkan atau kecualikan
#    trafik yang perlu dibentuk oleh CAKE agar latency gaming tetap rendah:
/ip firewall filter set [find action=fasttrack-connection] disabled=yes comment="Disabled by TRINET Anti-Lag CAKE QoS"

# 2. Buat Queue Types CAKE (Anti-Bufferbloat WAN) & FQ-CoDel (Per-Keluarga)
/queue type
remove [find name~"^trinet-"]
add kind=cake name=trinet-cake-down cake-bandwidth={$downM} cake-diffserv={$diffserv} cake-flowmode=triple-isolate cake-nat=yes cake-rtt-scheme=internet
add kind=cake name=trinet-cake-up cake-bandwidth={$upM} cake-diffserv={$diffserv} cake-flowmode=triple-isolate cake-nat=yes cake-ack-filter=filter cake-rtt-scheme=internet
add kind=fq-codel name=trinet-fqcodel fq-codel-ecn=yes

# 3. Pasang WAN Queue Tree Anti-Lag (eliminasi bufferbloat pada {$wan} & {$lan})
/queue tree
remove [find name~"^trinet-wan-"]
add name=trinet-wan-down parent={$lan} max-limit={$downM} queue=trinet-cake-down priority=1 comment="TRINET Anti-Lag CAKE Download"
add name=trinet-wan-up parent={$wan} max-limit={$upM} queue=trinet-cake-up priority=1 comment="TRINET Anti-Lag CAKE Upload"

# 4. Profil Soft-Isolir (1 Mbps — pelanggan masih bisa buka Portal Member & bayar tagihan)
/ip hotspot user profile
remove [find name="trinet-isolir"]
add name="trinet-isolir" rate-limit="1M/1M" shared-users=6 keepalive-timeout=2m comment="TRINET Soft-Isolir 1 Mbps"

# 5. Profil Paket Member Keluarga TRINET (dengan Burst & FQ-CoDel per-keluarga)
{$profilesBlock}
RSC;
    }

    /**
     * Push TRINET Family Profiles & Parent Global Anti-Lag Queue directly via MikroTik REST API.
     */
    public function pushProfilesToRouter(?Router $router = null, ?User $actor = null): array
    {
        $router = $router ?? $this->routers->primaryRouter();
        if (! $router) {
            return ['success' => false, 'message' => 'Tidak ada router utama yang dikonfigurasi.'];
        }

        $provider = $this->routers->forRouter($router);
        $plan = $this->calculatePlan();
        $synced = 0;
        $errors = [];

        // 1. Sync Soft-Isolir profile (1M/1M)
        $isoRes = $provider->syncHotspotProfile($router, [
            'name' => 'trinet-isolir',
            'rate-limit' => '1M/1M',
            'shared-users' => 6,
            'keepalive-timeout' => '2m',
        ]);
        $isoRes->success ? $synced++ : $errors[] = $isoRes->message;

        // 2. Sync all active Family Packages
        foreach (FamilyPackage::query()->where('is_active', true)->get() as $pkg) {
            $res = $provider->syncHotspotProfile($router, [
                'name' => $pkg->mikrotik_profile_name,
                'rate-limit' => $pkg->routerOsRateLimit(),
                'shared-users' => $pkg->default_max_devices,
                'keepalive-timeout' => '2m',
                'mac-cookie-timeout' => '30d',
            ]);
            $res->success ? $synced++ : $errors[] = "{$pkg->name}: {$res->message}";
        }

        // 3. Apply Global Anti-Lag Simple Queue Cap (88%)
        $downM = Formatters::mbpsNumber($plan['cake_download_mbps']).'M';
        $upM = Formatters::mbpsNumber($plan['cake_upload_mbps']).'M';
        $qRes = $provider->applyQueue($router, [
            'name' => 'trinet-global-antilag',
            'target' => '192.168.88.0/24',
            'max-limit' => "{$upM}/{$downM}",
            'priority' => '1/1',
            'comment' => 'TRINET Anti-Lag Global Bandwidth Cap',
        ]);
        $qRes->success ? $synced++ : $errors[] = $qRes->message;

        $this->audit->log(
            action: 'qos.antilag_pushed',
            module: 'qos',
            description: "Pushed TRINET Anti-Lag QoS & {$synced} profiles to {$router->name} ({$downM}/{$upM}).",
            target: $router,
            status: empty($errors) ? 'success' : 'failed',
            actor: $actor
        );

        return [
            'success' => empty($errors),
            'synced' => $synced,
            'errors' => $errors,
            'message' => empty($errors)
                ? "Berhasil push {$synced} profil Anti-Lag & Global Queue ke {$router->name}."
                : 'Sebagian gagal: '.implode('; ', $errors),
        ];
    }
}
