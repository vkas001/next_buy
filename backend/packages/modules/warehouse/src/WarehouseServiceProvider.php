<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse;

use App\Support\Modules\ModuleServiceProvider;
use Symfony\Component\Yaml\Yaml;

class WarehouseServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'warehouse';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Warehouse operations tables are operational data with no seeded
        // reference set; location/shift setup is per-company at runtime.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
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
