<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Hrm\Http\Middleware\RequireCompanyContext;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Human Resource Management module (company tier).
 *
 * Management routes come from the base ModuleServiceProvider (prefix
 * api/company/hrm, auth + module.enabled:hrm). HRM registers no inbound
 * device routes — biometric/device ingest is owned by the separate
 * `integrations` module, and HRM consumes normalized punches through the
 * AttendancePunchSink contract (plan §3.5, §10).
 */
class HrmServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'hrm';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // HRM ships no baseline rows in H1 (module skeleton). Default masters
        // (attendance policy, employment types), leave presets and pay
        // components arrive with their owning phases (H2/H4/H5/H7).
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Register HRM routes with the shared company-realm stack plus an explicit
     * company-context guard. HRM is company-tier (`CompanyScoped`); without a
     * company context the models would query non-existent tenant-tier tables.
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
