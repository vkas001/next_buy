<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality;

use App\Support\Modules\ModuleServiceProvider;
use Symfony\Component\Yaml\Yaml;

/**
 * Hospitality (hotel) module — company tier.
 *
 * Room types, rooms and rate plans are the front-office catalogue; guest
 * folios (and their charge lines) are the operational document. Reservations
 * are owned by the shared `appointments` capability and referenced softly
 * (no cross-module foreign keys). Routes are registered by the base
 * ModuleServiceProvider under `api/company/hospitality`.
 */
class HospitalityServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'hospitality';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // No baseline rows: every hotel configures its own room types, rooms
        // and rate plans. Reference data arrives through the CRUD API.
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
