<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Contracts\Interfaces\DocumentRepositoryInterface;
use Ibiz\Contracts\Interfaces\RegisterDocument;
use Ibiz\Modules\Sales\Repositories\SalesDocumentRepository;
use Ibiz\Modules\Sales\Services\SalesDocumentRegistrar;
use Ibiz\Modules\Sales\Services\SalesDocumentService;
use Symfony\Component\Yaml\Yaml;

class SalesServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'sales';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function register(): void
    {
        parent::register();

        // Cross-module read contract (§8.4): expose sales documents through
        // the shared DocumentRepositoryInterface.
        $this->app->singleton(DocumentRepositoryInterface::class, SalesDocumentRepository::class);

        // Cross-module write seam (e.g. hospitality folio → invoice): the
        // sales document service is resolvable by other modules without a
        // hard class dependency.
        $this->app->singleton(SalesDocumentService::class);

        // F3 composition contract — verticals register documents through this seam.
        $this->app->singleton(RegisterDocument::class, SalesDocumentRegistrar::class);
    }

    public function seed(string $connection): void
    {
        // Lookups seeded by monolith seeders.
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
