<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\AppModule;
use App\Services\Modules\ModuleManifestParser;
use Database\Seeders\AppModuleSeeder;

/**
 * Reconciles the live `app_modules` registry against its two sources of truth:
 * the shell/system list ({@see AppModuleSeeder::SYSTEM_APPS}) and every module
 * manifest. Used by `manifest:drift` and the CI drift test.
 */
class ModuleRegistryInspector
{
    /**
     * @return array{expected:int, actual:int, missing:array<int,string>, extra:array<int,string>, mismatched:array<int,string>, clean:bool}
     */
    public function drift(ModuleManifestParser $parser): array
    {
        $expected = $this->expected($parser);

        $actualRows = AppModule::query()
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->where('managed_by', 'seeder')
                    ->orWhere('managed_by', 'like', 'module:%');
            })
            ->get(['key', 'component_name']);

        $actualKeys = $actualRows->pluck('key')->all();

        $missing = array_values(array_diff(array_keys($expected), $actualKeys));
        $extra = array_values(array_diff($actualKeys, array_keys($expected)));

        $mismatched = [];
        foreach ($actualRows as $row) {
            if (array_key_exists($row->key, $expected) && $expected[$row->key] !== $row->component_name) {
                $mismatched[] = sprintf(
                    '%s (expected %s, got %s)',
                    $row->key,
                    $expected[$row->key] ?? 'null',
                    $row->component_name ?? 'null',
                );
            }
        }

        sort($missing);
        sort($extra);

        return [
            'expected' => count($expected),
            'actual' => count($actualKeys),
            'missing' => $missing,
            'extra' => $extra,
            'mismatched' => $mismatched,
            'clean' => $missing === [] && $extra === [] && $mismatched === [],
        ];
    }

    /**
     * Every row the seeder + manifests would create: key => component_name
     * (null for headless module rows).
     *
     * @return array<string, string|null>
     */
    public function expected(ModuleManifestParser $parser): array
    {
        $expected = [];

        foreach (AppModuleSeeder::SYSTEM_APPS as $app) {
            $expected[$app['key']] = $app['component_name'] ?? null;
        }

        foreach (glob(base_path('packages/modules/*/payloads/module.yaml')) ?: [] as $path) {
            $basePath = dirname(dirname($path));
            $key = basename($basePath);

            try {
                $manifest = $parser->parse($basePath);
            } catch (\Throwable) {
                continue;
            }

            $expected[$key] = null; // headless module row

            foreach ($manifest['apps'] ?? [] as $app) {
                $expected[$app['key']] = $app['component_name'] ?? null;
            }
        }

        return $expected;
    }
}
