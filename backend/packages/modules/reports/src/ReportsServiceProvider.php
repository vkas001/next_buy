<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports;

use App\Support\Modules\ModuleServiceProvider;
use Symfony\Component\Yaml\Yaml;

class ReportsServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'reports';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Reports are read-only — no seed data.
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
