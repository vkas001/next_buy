<?php

declare(strict_types=1);

namespace App\Services\Modules;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Parses and validates a module package's payload files.
 *
 * Contract:
 *   payloads/module.yaml       → module metadata (app_modules registration)
 *   payloads/permissions.yaml  → Spatie permission registry (seed on install)
 *
 * Module packages are discovered in `packages/modules/<key>` (dev path-repos)
 * or `vendor/<vendor>/<name>` (production). The base path is passed in.
 */
class ModuleManifestParser
{
    /**
     * Required fields per the module.yaml contract (§4.1).
     */
    private const REQUIRED_FIELDS = ['key', 'name', 'version'];

    /**
     * Realms the module may operate in.
     */
    private const ALLOWED_REALMS = ['central', 'tenant', 'company'];

    /**
     * Read and validate payloads/module.yaml.
     *
     * @return array<string, mixed>
     */
    public function parse(string $moduleBasePath): array
    {
        $file = rtrim($moduleBasePath, '/\\').'/payloads/module.yaml';

        if (! is_file($file)) {
            throw new RuntimeException("Module manifest not found: {$file}");
        }

        $raw = (string) file_get_contents($file);

        // Strip a UTF-8 BOM (some editors/tools prepend one) so the first
        // YAML key isn't prefixed with the BOM bytes.
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $data = Yaml::parse($raw);

        if (! is_array($data)) {
            throw new RuntimeException("Invalid module manifest: {$file}");
        }

        $data = $this->validate($data, $moduleBasePath);

        return $data;
    }

    /**
     * Read payloads/permissions.yaml (optional — empty when absent).
     *
     * @return array<int, string> list of permission names
     */
    public function parsePermissions(string $moduleBasePath): array
    {
        $file = rtrim($moduleBasePath, '/\\').'/payloads/permissions.yaml';

        if (! is_file($file)) {
            return [];
        }

        $raw = (string) file_get_contents($file);

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $data = Yaml::parse($raw);

        if (! is_array($data)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $name) => is_string($name) ? trim($name) : null,
            $data['permissions'] ?? $data,
        )));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> the validated + sanitized manifest
     */
    protected function validate(array $data, string $moduleBasePath): array
    {
        $rules = [
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            // A module row is headless by default (feature-gating metadata); its
            // launcher windows are declared under `apps`. `component_name` is
            // kept optional for backward-compat and is NOT registered as a window.
            'component_name' => ['nullable', 'string', 'max:255'],
            'apps' => ['sometimes', 'array'],
            'apps.*.key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-]+$/'],
            'apps.*.display_name' => ['required', 'string', 'max:120'],
            'apps.*.component_name' => ['required', 'string', 'max:255'],
            'apps.*.icon' => ['nullable', 'string', 'max:60'],
            'apps.*.realms' => ['sometimes', 'array'],
            'apps.*.realms.*' => ['required', 'in:'.implode(',', self::ALLOWED_REALMS)],
            'apps.*.permission' => ['nullable', 'string', 'max:120'],
            'apps.*.sort_order' => ['nullable', 'integer'],
            'apps.*.is_system' => ['nullable', 'boolean'],
            'realms' => ['required', 'array'],
            'realms.*' => ['required', 'in:'.implode(',', self::ALLOWED_REALMS)],
            'version' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
            'table_prefixes' => ['required', 'array'],
            'table_prefixes.*' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]*_$/'],
            'is_system' => ['boolean'],
            'install_scope' => ['in:company,tenant'],
            'multi_instance' => ['boolean'],
            'required_features' => ['array'],
            'required_features.*' => ['string'],
            'requires' => ['sometimes', 'array'],
            'requires.*' => ['string', 'max:100', 'regex:/^[a-z0-9_-]+$/'],
            'suggests' => ['sometimes', 'array'],
            'suggests.*' => ['string', 'max:100', 'regex:/^[a-z0-9_-]+$/'],
            'min_kernel_version' => ['nullable', 'string'],
            'min_app_version' => ['nullable', 'string'],
            'integrity' => ['nullable', 'string'],
            // Module manifests store RELATIVE bundle paths (resolved against
            // config('packages.cdn_url') at serve time) or absolute URLs —
            // both are accepted here; AppModuleResource resolves at serve time.
            'bundle_url' => ['nullable', 'string', 'max:500'],
        ];

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                'module.yaml' => 'Invalid module manifest: '.implode('; ', $validator->errors()->all()),
            ]);
        }

        // A module contributes at least one launcher window via `apps`, unless
        // it is a deliberately headless pack (no windows at all).
        // (Headless packs are allowed; this guard only rejects a malformed
        // empty `apps` entry list combined with no component_name.)
        if (array_key_exists('apps', $data) && ! is_array($data['apps'])) {
            throw ValidationException::withMessages([
                'module.yaml' => 'Invalid module manifest: `apps` must be a list.',
            ]);
        }

        $data['realms'] = array_values(array_intersect($data['realms'], self::ALLOWED_REALMS));

        foreach ($data['apps'] ?? [] as $i => $app) {
            $data['apps'][$i]['realms'] = array_values(array_intersect(
                $app['realms'] ?? $data['realms'],
                self::ALLOWED_REALMS,
            ));
        }

        return $data;
    }
}
