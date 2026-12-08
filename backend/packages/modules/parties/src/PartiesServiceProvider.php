<?php

declare(strict_types=1);

namespace Ibiz\Modules\Parties;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Contracts\Interfaces\ResolveParty;
use Ibiz\Modules\Parties\Services\PartyResolver;
use Symfony\Component\Yaml\Yaml;

class PartiesServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'parties';
    }

    public function register(): void
    {
        parent::register();

        // F3 composition contract — verticals resolve/create parties through this seam.
        $this->app->singleton(ResolveParty::class, PartyResolver::class);
    }

    public function manifest(): array
    {
        return $this->parseManifest();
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
