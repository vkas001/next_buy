<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Integrations\Http\Middleware\ResolveIntegrationHost;
use Ibiz\Modules\Integrations\Services\IntegrationProviderRegistry;
use Ibiz\Modules\IntegrationZkteco\Http\Middleware\VerifyZktecoDevice;
use Ibiz\Modules\IntegrationZkteco\Provider\ZktecoProvider;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoCommandBuilder;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoProtocol;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * ZKTeco PUSH (iclock) provider module. Depends on the `integrations`
 * framework: it seeds the `zkteco` definition + device-model catalog (central
 * migrations), registers its provider factory, and owns the device-facing
 * `/iclock/*` protocol routes.
 */
class IntegrationZktecoServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'integration-zkteco';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(ZktecoProtocol::class);
        $this->app->singleton(ZktecoCommandBuilder::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Central migrations run on the default (central) connection for
        // `php artisan migrate` and for the module installer, seeding the
        // `zkteco` provider definition and its device-model catalog.
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/central');

        // Register the brand factory with the framework registry. (Every
        // service provider's register() has run before any boot(), so the
        // registry singleton from the integrations module exists by now.)
        $this->app->make(IntegrationProviderRegistry::class)
            ->register(ZktecoProvider::DEFINITION_KEY, static fn (): ZktecoProvider => new ZktecoProvider(
                new ZktecoCommandBuilder,
            ));

        $this->registerIclockRoutes();
    }

    public function seed(string $connection): void
    {
        // Provider definitions + device models are seeded by central migrations.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Device routes are deliberately NOT the base registerRoutes() stack: a
     * ZKTeco device has no Passport token and no X-Tenant header. The company
     * is resolved from the bound host and the device authenticates by serial
     * number + issued communication key (plan §3.3/§3.4).
     */
    protected function registerIclockRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/iclock.php';

        if (! is_file($routesFile)) {
            return;
        }

        RateLimiter::for('zkteco-iclock-ip', function (Request $request): Limit {
            return Limit::perMinute(240)->by('zkteco-iclock-ip:'.$request->ip());
        });

        RateLimiter::for('zkteco-iclock-device', function (Request $request): Limit {
            $device = $request->attributes->get('zkteco_device');
            $companyId = $request->attributes->get('integration_company_id');

            $key = $device !== null
                ? 'zkteco-iclock-device:'.$companyId.':'.$device->id
                : 'zkteco-iclock-device:unresolved:'.$request->ip();

            return Limit::perMinute(120)->by($key);
        });

        Route::middleware([
            'throttle:zkteco-iclock-ip',
            ResolveIntegrationHost::class,
            VerifyZktecoDevice::class,
            'throttle:zkteco-iclock-device',
        ])
            ->prefix('iclock')
            ->group($routesFile);
    }

    /**
     * @return array<string, mixed>
     */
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
