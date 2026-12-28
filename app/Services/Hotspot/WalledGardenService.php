<?php

namespace App\Services\Hotspot;

use App\Models\PaymentGateway;
use App\Models\Router;
use App\Models\User;
use App\Models\WalledGardenEntry;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;

class WalledGardenService
{
    public function __construct(
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
    ) {}

    /**
     * Build scoped, minimal walled-garden domain recommendations (no overly broad wildcards).
     *
     * @return array<int, array{domain: string, category: string}>
     */
    public function recommendedDomains(): array
    {
        $publicDomain = trim((string) config('netcontrol.hotspot.public_domain', 'trinet.web.id'));
        $portalHost = parse_url((string) config('netcontrol.hotspot.portal_url', ''), PHP_URL_HOST) ?: $publicDomain;

        $domains = [
            ['domain' => $publicDomain, 'category' => 'noc'],
        ];

        if ($portalHost && $portalHost !== $publicDomain) {
            $domains[] = ['domain' => $portalHost, 'category' => 'portal'];
        }

        // Scoped payment gateway domains only for active gateways
        $activeProviders = PaymentGateway::query()
            ->where('is_active', true)
            ->pluck('provider')
            ->all();

        $providerDomains = [
            'duitku' => ['passport.duitku.com', 'sandbox.duitku.com'],
            'doku' => ['api.doku.com', 'api-sandbox.doku.com', 'jokul.doku.com'],
            'midtrans' => ['api.midtrans.com', 'api.sandbox.midtrans.com', 'app.midtrans.com'],
            'tripay' => ['tripay.co.id'],
            'pixpayz' => ['api.pixpayz.com'],
            'digitalpedia' => ['api.digitalpedia.id'],
        ];

        foreach ($activeProviders as $provider) {
            foreach ($providerDomains[$provider] ?? [] as $domain) {
                $domains[] = ['domain' => $domain, 'category' => 'payment_gateway'];
            }
        }

        return collect($domains)->unique('domain')->values()->all();
    }

    /**
     * Auto-configure scoped Walled Garden entries on a router and persist tracking records.
     *
     * @return array{router: string, synced: int, failed: int, entries: array<int, WalledGardenEntry>}
     */
    public function autoConfigure(Router $router, ?User $actor = null): array
    {
        $provider = $this->routerManager->forRouter($router);
        $recommended = $this->recommendedDomains();
        $synced = 0;
        $failed = 0;
        $entries = [];

        foreach ($recommended as $item) {
            $entry = WalledGardenEntry::query()->updateOrCreate(
                ['router_id' => $router->id, 'domain' => $item['domain']],
                ['category' => $item['category'], 'action' => 'allow']
            );

            $res = $provider->syncWalledGardenDomain($router, $entry->domain, 'allow', "netcontrol-noc:{$entry->category}");

            if ($res->success) {
                $entry->forceFill([
                    'mikrotik_id' => $res->payload['mikrotik_id'] ?? $entry->mikrotik_id,
                    'sync_status' => $provider->isSimulated() ? 'simulated' : 'synced',
                    'last_verified_at' => now()->utc(),
                    'last_error' => null,
                ])->save();
                $synced++;
            } else {
                $entry->forceFill([
                    'sync_status' => 'failed',
                    'last_error' => $res->message,
                ])->save();
                $failed++;
            }

            $entries[] = $entry;
        }

        $this->audit->log(
            action: 'hotspot.walled_garden_configured',
            module: 'hotspot',
            description: "Auto-configured {$synced} Walled Garden entries on {$router->name} ({$failed} failed).",
            target: $router,
            newValues: ['domains' => array_column($recommended, 'domain')],
            status: $failed === 0 ? 'success' : 'failed',
            actor: $actor
        );

        return [
            'router' => $router->name,
            'synced' => $synced,
            'failed' => $failed,
            'entries' => $entries,
        ];
    }

    /**
     * Add a custom scoped domain (rejects overly broad wildcards like "*" or "*.com").
     */
    public function addDomain(Router $router, string $domain, string $category = 'supporting', ?User $actor = null): WalledGardenEntry
    {
        $domain = strtolower(trim($domain));
        if ($domain === '' || $domain === '*' || preg_match('/^\*?\.?[a-z]{2,4}$/', $domain) || str_contains($domain, ' ')) {
            throw new \InvalidArgumentException('Overly broad wildcard or invalid domain is not permitted in Walled Garden.');
        }

        $entry = WalledGardenEntry::query()->updateOrCreate(
            ['router_id' => $router->id, 'domain' => $domain],
            ['category' => $category, 'action' => 'allow']
        );

        $provider = $this->routerManager->forRouter($router);
        $res = $provider->syncWalledGardenDomain($router, $domain, 'allow', "netcontrol-noc:{$category}");

        $entry->forceFill([
            'mikrotik_id' => $res->payload['mikrotik_id'] ?? $entry->mikrotik_id,
            'sync_status' => $res->success ? ($provider->isSimulated() ? 'simulated' : 'synced') : 'failed',
            'last_verified_at' => $res->success ? now()->utc() : null,
            'last_error' => $res->success ? null : $res->message,
        ])->save();

        return $entry;
    }

    /**
     * Verify all local Walled Garden entries actually exist on the router.
     */
    public function verify(Router $router): array
    {
        $provider = $this->routerManager->forRouter($router);
        $remote = collect($provider->getWalledGardenEntries($router))
            ->keyBy(fn ($row) => (string) ($row['dst_host'] ?? $row['dst-host'] ?? ''));
        $entries = WalledGardenEntry::query()->where('router_id', $router->id)->get();

        $verified = 0;
        $missing = 0;

        foreach ($entries as $entry) {
            if ($remote->has($entry->domain)) {
                $r = $remote->get($entry->domain);
                $entry->forceFill([
                    'mikrotik_id' => $r['id'] ?? $r['.id'] ?? $entry->mikrotik_id,
                    'sync_status' => $provider->isSimulated() ? 'simulated' : 'synced',
                    'last_verified_at' => now()->utc(),
                    'last_error' => null,
                ])->save();
                $verified++;
            } else {
                $entry->forceFill([
                    'sync_status' => 'pending',
                    'last_error' => 'Not found on router during verification.',
                ])->save();
                $missing++;
            }
        }

        return ['verified' => $verified, 'missing' => $missing, 'total' => $entries->count()];
    }

    public function removeEntry(WalledGardenEntry $entry, ?User $actor = null): void
    {
        $router = $entry->router;
        if ($router && $entry->mikrotik_id) {
            $this->routerManager->forRouter($router)->removeWalledGardenEntry($router, $entry->mikrotik_id);
        }
        $entry->delete();
    }
}
