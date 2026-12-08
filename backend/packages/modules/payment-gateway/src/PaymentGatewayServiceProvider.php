<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway;

use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

class PaymentGatewayServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'payment-gateway';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function register(): void
    {
        parent::register();

        // Merge package config
        $this->mergeConfigFrom(
            __DIR__.'/../config/payment-gateway.php',
            'payment-gateway'
        );
    }

    public function boot(): void
    {
        parent::boot();

        // Register central-tier migrations so they run on the central DB
        // (both for RefreshDatabase in tests and for php artisan migrate).
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/central');

        $this->registerCallbackRoutes();
        $this->registerTenantRoutes();
        $this->registerCentralRoutes();
    }

    public function seed(string $connection): void
    {
        // Gateway definitions are seeded via a dedicated migration.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Register auth-exempt callback routes (realm-agnostic, resolved via the
     * central payment_gateway_references index). Loaded at boot — NOT gated by
     * module.enabled (callbacks arrive before any tenant context).
     */
    protected function registerCallbackRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/callback.php';

        if (! is_file($routesFile)) {
            return;
        }

        Route::middleware(['throttle:payment-callback'])
            ->prefix('api/v2/payments/callback')
            ->group($routesFile);
    }

    /**
     * Tenant-realm routes (module purchase) — same middleware stack as
     * routes/api/tenant.php. Gated by permission, not module.enabled.
     */
    protected function registerTenantRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/tenant.php';

        if (! is_file($routesFile)) {
            return;
        }

        Route::middleware([
            'throttle:tenant-api',
            'initialize.tenancy.by.header',
            'auth:api',
            'ensure.token.tenant.matches',
            'resolve.tenant.scope',
        ])->prefix('api')->group($routesFile);
    }

    /**
     * Central admin routes (gateway credential management) — same middleware
     * stack as routes/api/central.php.
     */
    protected function registerCentralRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/central.php';

        if (! is_file($routesFile)) {
            return;
        }

        Route::middleware(['auth:api', 'ensure.token.tenant.matches', 'throttle:central-admin'])
            ->prefix('api/central')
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
