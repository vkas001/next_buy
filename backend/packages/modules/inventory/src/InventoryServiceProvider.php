<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory;

use App\Support\Modules\ModuleServiceProvider;
use Ibiz\Contracts\Interfaces\ReserveStock;
use Ibiz\Modules\Inventory\Services\StockReservationGateway;
use Symfony\Component\Yaml\Yaml;

class InventoryServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'inventory';
    }

    public function register(): void
    {
        parent::register();

        // F3 composition contract — verticals reserve/issue stock through this seam.
        $this->app->singleton(ReserveStock::class, StockReservationGateway::class);
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // Inventory lookups are seeded by the monolith's existing seeders.
        // No additional module-specific seeding required for the pilot.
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
