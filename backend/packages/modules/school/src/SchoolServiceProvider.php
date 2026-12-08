<?php

declare(strict_types=1);

namespace Ibiz\Modules\School;

use App\Support\Modules\ModuleServiceProvider;
use Symfony\Component\Yaml\Yaml;

/**
 * School vertical module (company tier).
 *
 * Management routes come from the base ModuleServiceProvider (prefix
 * api/company/school, auth + module.enabled:school). All School models are
 * CompanyScoped, so isolation is by company database — the `resolve.tenant.scope`
 * middleware activates the active company connection before the routes run.
 */
class SchoolServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'school';
    }

    public function manifest(): array
    {
        return $this->parseManifest();
    }

    public function seed(string $connection): void
    {
        // School ships no baseline rows; academic years, classes and sections
        // are always company-owned setup data.
    }

    protected function moduleBasePath(): string
    {
        return dirname(__DIR__, 1);
    }

    /**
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
