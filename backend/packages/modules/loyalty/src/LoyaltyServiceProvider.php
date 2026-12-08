<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Modules\Loyalty\Observers\SalesDocumentObserver;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Symfony\Component\Yaml\Yaml;

class LoyaltyServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'loyalty';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Reference data is seeded per company by the company seeder / numbering:sync.
    }

    public function boot(): void
    {
        parent::boot();

        if (class_exists(SalesDocument::class)) {
            SalesDocument::observe(SalesDocumentObserver::class);
        }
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
