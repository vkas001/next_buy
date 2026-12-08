<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Performance\Http\Middleware\RequireCompanyContext;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Performance Management (PMS) module (company tier, plan §16 H10).
 *
 * All `perf_*` tables live in the company database and every model uses
 * App\Traits\CompanyScoped. Routes come from the base ModuleServiceProvider
 * stack (prefix api/company/performance, auth + module.enabled:performance)
 * plus an explicit company-context guard, because CompanyScoped models fall
 * back to the tenant connection without an active company context.
 *
 * Employees are soft-referenced by integer id (`hrm_employees` is owned by the
 * HRM module, a declared dependency — never imported here).
 */
class PerformanceServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'performance';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Performance ships no baseline rows; goals/cycles/mappings are
        // created by users per company.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Register routes with the shared company-realm stack plus a company-context
     * guard (performance masters are company-scoped, not branch/FY scoped).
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
