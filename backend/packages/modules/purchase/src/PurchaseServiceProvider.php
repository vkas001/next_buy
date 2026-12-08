<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase;

use App\Support\Modules\ModuleServiceProvider;
use Symfony\Component\Yaml\Yaml;

class PurchaseServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'purchase';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Purchase reference data (purchase types) is seeded per company by
        // Ibiz\Modules\Purchase\Database\Seeders\PurchaseTypeSeeder during provisioning.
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
