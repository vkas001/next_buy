<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Integrations\Http\Middleware\ResolveIntegrationHost;
use Ibiz\Modules\Integrations\Http\Middleware\VerifyDeviceSignature;
use Ibiz\Modules\Integrations\Providers\GenericWebhook\GenericWebhookProvider;
use Ibiz\Modules\Integrations\Services\CredentialVault;
use Ibiz\Modules\Integrations\Services\IntegrationConsumerRegistry;
use Ibiz\Modules\Integrations\Services\IntegrationDeviceModelCatalog;
use Ibiz\Modules\Integrations\Services\IntegrationProviderRegistry;
use Ibiz\Modules\Integrations\Services\SignatureService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Device & attendance integration framework.
 *
 * Management + central routes come from the base ModuleServiceProvider
 * (prefix `api/company/integrations`, auth + module.enabled). The inbound
 * device route group is registered separately: it resolves the company from
 * the bound host (no `X-Tenant` header, no Passport token) and authenticates
 * the device by HMAC — see `v2-integration-module-plan.md` §6.4.
 */
class IntegrationsServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'integrations';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(IntegrationProviderRegistry::class);
        $this->app->singleton(IntegrationConsumerRegistry::class);
        $this->app->singleton(SignatureService::class);
        $this->app->singleton(CredentialVault::class);
        $this->app->singleton(IntegrationDeviceModelCatalog::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Central-tier migrations (the shared provider-definitions catalog) so
        // they run on the central connection for `php artisan migrate` and for
        // RefreshDatabase in tests, mirroring the payment-gateway module.
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/central');

        // The framework's own reference provider. Brand modules register their
        // own factories the same way in their boot().
        $this->app->make(IntegrationProviderRegistry::class)
            ->register('generic_webhook', static fn (): GenericWebhookProvider => new GenericWebhookProvider);

        $this->registerCentralRoutes();
        $this->registerIngestRoutes();
    }

    public function seed(string $connection): void
    {
        // Provider definitions are seeded by central migrations.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Central admin routes (provider definitions catalog) — same middleware
     * stack as routes/api/central.php.
     */
    protected function registerCentralRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/central.php';

        if (! is_file($routesFile)) {
            return;
        }

        Route::middleware(['auth:api', 'ensure.token.tenant.matches', 'throttle:central-admin'])
            ->prefix('api/central/integrations')
            ->group($routesFile);
    }

    /**
     * Inbound device/gateway routes. Deliberately NOT the base registerRoutes()
     * stack: a device has no Passport token and no `X-Tenant` header, so the
     * company is resolved from the bound host and the device authenticates with
     * its own HMAC secret (plan §3.3, §6.4).
     */
    protected function registerIngestRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/ingest.php';

        if (! is_file($routesFile)) {
            return;
        }

        RateLimiter::for('integration-ingest-ip', function (Request $request): Limit {
            // Pre-authentication guard: bound unauthenticated work (host
            // resolution, signature checks) per IP. Never keyed on a header.
            return Limit::perMinute(240)->by('integration-ingest-ip:'.$request->ip());
        });

        RateLimiter::for('integration-ingest-device', function (Request $request): Limit {
            // Post-authentication guard: keyed on the VERIFIED device and its
            // company, so a forged X-Device-Id cannot mint fresh buckets and
            // identically-numbered devices in different companies do not share.
            $device = $request->attributes->get('integration_device');
            $companyId = $request->attributes->get('integration_company_id');

            $key = $device !== null
                ? 'integration-ingest-device:'.$companyId.':'.$device->id
                : 'integration-ingest-device:unresolved:'.$request->ip();

            return Limit::perMinute(120)->by($key);
        });

        Route::middleware([
            'throttle:integration-ingest-ip',
            ResolveIntegrationHost::class,
            VerifyDeviceSignature::class,
            'throttle:integration-ingest-device',
        ])
            ->prefix('api/company/integrations')
            ->group($routesFile);
    }

    private function parseManifest(): array
    {
        $file = $this->moduleBasePath().'/payloads/module.yaml';
        $raw = (string) file_get_contents($file);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        return Yaml::parse($raw) ?? [];
    }
}
