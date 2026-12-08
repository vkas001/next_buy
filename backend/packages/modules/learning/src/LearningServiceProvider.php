<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Learning\Http\Middleware\RequireCompanyContext;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Learning & Development (LMS) module (company tier, plan §16 H11).
 *
 * All `learn_*` tables live in the company database and every model uses
 * App\Traits\CompanyScoped. Routes come from the base ModuleServiceProvider
 * stack (prefix api/company/learning, auth + module.enabled:learning) plus an
 * explicit company-context guard, because CompanyScoped models fall back to the
 * tenant connection without an active company context.
 */
class LearningServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'learning';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Learning ships no baseline rows; the course catalogue is authored per company.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Register routes with the shared company-realm stack plus a company-context
     * guard (learning data is company-scoped, not branch/FY scoped).
     */
    protected function registerRoutes(): void
    {
        $routesFile = $this->moduleBasePath().'/routes/api.php';

        if (! is_file($routesFile)) {
            return;
        }

        Route::middleware([
            'throttle:tenant-api',
            'initialize.tenancy.by.header',
            'auth:api',
            'ensure.token.tenant.matches',
            'resolve.tenant.scope',
            RequireCompanyContext::class,
            'module.enabled:'.$this->key(),
        ])
            ->prefix("api/company/{$this->key()}")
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
