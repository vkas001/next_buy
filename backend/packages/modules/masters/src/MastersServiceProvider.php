<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Symfony\Component\Yaml\Yaml;

class MastersServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'masters';
    }

    public function boot(): void
    {
        parent::boot();

        // Share one money-precision lookup per request for the active company
        // (R58/R59). CompanyCurrencySetting is the operational source of truth.
        $this->app->singleton(CompanyMoneyPrecision::class);
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Masters reference data is seeded per company during provisioning by
        // Ibiz\Modules\Masters\Database\Seeders\MastersDatabaseSeeder
        // (CompanyDatabaseManager::seed).
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
     * Parse payloads/module.yaml with BOM tolerance.
     *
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
