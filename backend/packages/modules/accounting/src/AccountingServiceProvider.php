<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\Accounting\Services\LedgerPoster;
use Symfony\Component\Yaml\Yaml;

class AccountingServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'accounting';
    }

    public function register(): void
    {
        parent::register();

        // F3 composition contract — verticals post balanced ledger entries through this seam.
        $this->app->singleton(PostTransaction::class, LedgerPoster::class);
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Accounting lookups are seeded by the monolith's existing seeders.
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
