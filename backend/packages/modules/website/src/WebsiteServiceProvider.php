<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Website\Http\Middleware\ResolvePublicWebsite;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Website module (company tier).
 *
 * Management routes come from the base ModuleServiceProvider (prefix
 * api/company/website, auth + module.enabled). Public routes are registered
 * here with a dedicated, narrow method: no auth and no module.enabled — the
 * host -> company resolution and module availability check happen inside
 * ResolvePublicWebsite instead, so the base middleware stack is untouched for
 * every other module.
 */
class WebsiteServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'website';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function boot(): void
    {
        parent::boot();

        $this->registerRateLimiter();
        $this->registerPublicRoutes();
    }

    public function seed(string $connection): void
    {
        // Website settings are created on first management write; no seed data.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Public website routes (plan §2.3 / §7).
     *
     * Deliberately NOT the base registerRoutes() stack: a public visitor has
     * no Passport token, and `module.enabled` would require an authenticated
     * tenant context. ResolvePublicWebsite does the dedicated public
     * availability check (host -> central company_domains -> tenant + company,
     * then module-install state) and returns a neutral 404 on any miss.
     */
    protected function registerPublicRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/public.php';

        if (! is_file($routesFile)) {
            return;
        }

        Route::middleware([
            'throttle:public-website',
            ResolvePublicWebsite::class,
        ])
            ->prefix('api/public/website')
            ->group($routesFile);
    }

    protected function registerRateLimiter(): void
    {
        RateLimiter::for('public-website', function (Request $request) {
            return Limit::perMinute(120)->by('website:'.$request->ip());
        });

        // Strict limiter for the public contact form (plan §13).
        RateLimiter::for('public-website-contact', function (Request $request) {
            return Limit::perMinute(5)->by('website-contact:'.$request->ip());
        });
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
