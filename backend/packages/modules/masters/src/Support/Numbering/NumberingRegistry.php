<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Support\Numbering;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Discovers numberable document families from every module's
 * `payloads/numbering.yaml`.
 *
 * Nothing about a document type is hardcoded here — adding a module (or a new
 * series to an existing one) is a manifest-only change. Types are keyed by a
 * stable, module-prefixed string (e.g. `sales.invoice`) so a class rename never
 * orphans existing sequences.
 */
final class NumberingRegistry
{
    /**
     * @return array<string, array<string, mixed>> keyed by numbering type key
     */
    public function definitions(): array
    {
        $definitions = [];

        foreach ($this->manifestFiles() as $moduleKey => $file) {
            foreach ($this->parse($file) as $entry) {
                $key = trim((string) ($entry['key'] ?? ''));

                if ($key === '') {
                    continue;
                }

                if (isset($definitions[$key])) {
                    throw new RuntimeException("Duplicate numbering type key [{$key}] declared by modules [{$definitions[$key]['module_key']}] and [{$moduleKey}].");
                }

                $definitions[$key] = array_merge([
                    'key' => $key,
                    'label' => $key,
                    'module_key' => $moduleKey,
                    'model' => null,
                    'scopes' => ['branch', 'terminal', 'fiscal_year'],
                    'series' => [],
                    'required' => false,
                    'default_format' => '{BRANCH_CODE}-{TERMINAL_CODE}-{FY_CODE}-{NUMBER}',
                    'default_padding' => 4,
                    'reset_period' => 'fiscal_year',
                    'is_active' => true,
                ], $entry, ['key' => $key, 'module_key' => $moduleKey]);
            }
        }

        ksort($definitions);

        return $definitions;
    }

    /**
     * @return array<string, string> module key => manifest path
     */
    private function manifestFiles(): array
    {
        // Dev installs symlink vendor/<vendor>/<name> to packages/modules/<key>,
        // so the same manifest is reachable through both globs. Deduplicate by
        // real path (packages/modules wins, being globbed first).
        $resolved = [];

        $globs = [
            base_path('packages/modules/*/payloads/numbering.yaml'),
            base_path('vendor/*/*/payloads/numbering.yaml'),
        ];

        foreach ($globs as $glob) {
            foreach (glob($glob) ?: [] as $file) {
                $real = realpath($file) ?: $file;

                if (isset($resolved[$real])) {
                    continue;
                }

                $resolved[$real] = basename(dirname($file, 2));
            }
        }

        $files = [];

        foreach ($resolved as $real => $moduleKey) {
            $files[$moduleKey] = $real;
        }

        return $files;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parse(string $file): array
    {
        $raw = (string) file_get_contents($file);

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $data = Yaml::parse($raw);

        if (! is_array($data)) {
            return [];
        }

        $entries = $data['numbering'] ?? $data;

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }
}
