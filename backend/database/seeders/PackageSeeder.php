<?php

namespace Database\Seeders;

use App\Models\Package;
use App\Models\PackageFeature;
use App\Services\Modules\ModuleManifestParser;
use Illuminate\Database\Seeder;

/**
 * Seeds the subscription feature registry and the packages.
 *
 * The registry mirrors the actual module packages:
 *   - core capabilities (`core:*`) — available to every package;
 *   - capability codes declared by a module manifest's `required_features`;
 *   - one `{module-key}:enabled` feature per **installable** module
 *     (`is_system: false`) so a package can entitle whole modules.
 *
 * Source of truth for modules is the manifests under packages/modules.
 */
class PackageSeeder extends Seeder
{
    /**
     * @var array<int, array{key: string, name: string, is_system: bool, required_features: array<int, string>}>|null
     */
    private ?array $manifests = null;

    public function run(): void
    {
        $this->createFeatures();
        $this->createPackages();
    }

    private function createFeatures(): void
    {
        $sort = 0;

        // 1) Core capabilities — every package includes these.
        foreach ([
            ['code' => 'core:invoicing', 'name' => 'Core Invoicing', 'category' => 'accounting'],
            ['code' => 'core:expenses', 'name' => 'Expense Tracking', 'category' => 'accounting'],
        ] as $feature) {
            PackageFeature::updateOrCreate(['code' => $feature['code']], [
                'name' => $feature['name'],
                'category' => $feature['category'],
                'is_core' => true,
                'is_active' => true,
                'sort_order' => ++$sort,
            ]);
        }

        // 2) Capability codes declared by module manifests.
        foreach ($this->declaredFeatureCodes() as $code) {
            PackageFeature::updateOrCreate(['code' => $code], [
                'name' => $this->humanize($code),
                'category' => $this->categoryForCode($code),
                'is_core' => false,
                'is_active' => true,
                'sort_order' => ++$sort,
            ]);
        }

        // 3) One `{key}:enabled` feature per installable module package.
        foreach ($this->manifests() as $manifest) {
            if ($manifest['is_system']) {
                continue;
            }

            PackageFeature::updateOrCreate(['code' => $manifest['key'].':enabled'], [
                'name' => $manifest['name'],
                'category' => $this->categoryForKey($manifest['key']),
                'is_core' => false,
                'is_active' => true,
                'sort_order' => ++$sort,
            ]);
        }

        $this->command?->info('Seeded '.PackageFeature::query()->count().' package features.');
    }

    private function createPackages(): void
    {
        $core = ['core:invoicing', 'core:expenses'];
        $capabilities = $this->declaredFeatureCodes();
        $moduleCodes = array_map(
            fn (array $m): string => $m['key'].':enabled',
            array_values(array_filter($this->manifests(), fn (array $m): bool => ! $m['is_system'])),
        );

        $available = PackageFeature::query()->pluck('code')->all();

        $packages = [
            [
                'name' => 'basic',
                'display_name' => 'Basic',
                'description' => 'Perfect for freelancers and small businesses just getting started',
                'price' => 99900,
                'billing_cycle' => 'monthly',
                'max_users' => 2,
                'max_companies' => 1,
                'max_storage_mb' => 500,
                'max_invoices_per_month' => 50,
                'max_clients' => 25,
                'is_active' => true,
                'sort_order' => 1,
                'features' => $core,
            ],
            [
                'name' => 'standard',
                'display_name' => 'Standard',
                'description' => 'Ideal for growing businesses with expanding needs',
                'price' => 299900,
                'billing_cycle' => 'monthly',
                'max_users' => 5,
                'max_companies' => 3,
                'max_storage_mb' => 2000,
                'max_invoices_per_month' => 200,
                'max_clients' => 100,
                'is_active' => true,
                'sort_order' => 2,
                'features' => array_merge($core, [
                    'integrations:enabled',
                    'integration:devices',
                ]),
            ],
            [
                'name' => 'premium',
                'display_name' => 'Premium',
                'description' => 'Advanced features for established businesses',
                'price' => 799900,
                'billing_cycle' => 'monthly',
                'max_users' => 15,
                'max_companies' => 10,
                'max_storage_mb' => 10000,
                'max_invoices_per_month' => 1000,
                'max_clients' => 500,
                'is_active' => true,
                'sort_order' => 3,
                'features' => array_merge($core, $capabilities, [
                    'integrations:enabled',
                    'payment-gateway:enabled',
                    'hrm:enabled',
                    'integration-zkteco:enabled',
                    'website:enabled',
                ]),
            ],
            [
                'name' => 'enterprise',
                'display_name' => 'Enterprise',
                'description' => 'Complete solution for large organizations',
                'price' => 1999900,
                'billing_cycle' => 'monthly',
                'max_users' => -1,
                'max_companies' => -1,
                'max_storage_mb' => -1,
                'max_invoices_per_month' => -1,
                'max_clients' => -1,
                'is_active' => true,
                'sort_order' => 4,
                'features' => $available, // everything
            ],
        ];

        foreach ($packages as $packageData) {
            $codes = array_values(array_unique(array_intersect($packageData['features'], $available)));
            unset($packageData['features']);

            $package = Package::firstOrCreate(['name' => $packageData['name']], $packageData);

            $featureIds = PackageFeature::query()->whereIn('code', $codes)->pluck('id')->all();
            $package->packageFeatures()->syncWithoutDetaching($featureIds);

            // Keep the denormalized JSON cache in step with the pivot.
            $package->forceFill(['features' => $codes])->save();

            $this->command?->info("Seeded package: {$package->display_name} ({$package->name})");
        }

        $this->command?->info('Module features: '.count($moduleCodes).', capability codes: '.count($capabilities).'.');
    }

    /**
     * @return array<int, string>
     */
    private function declaredFeatureCodes(): array
    {
        $codes = [];

        foreach ($this->manifests() as $manifest) {
            foreach ($manifest['required_features'] as $code) {
                $codes[$code] = $code;
            }
        }

        return array_values($codes);
    }

    /**
     * @return array<int, array{key: string, name: string, is_system: bool, required_features: array<int, string>}>
     */
    private function manifests(): array
    {
        if ($this->manifests !== null) {
            return $this->manifests;
        }

        $parser = app(ModuleManifestParser::class);
        $manifests = [];

        foreach (glob(base_path('packages/modules/*/payloads/module.yaml')) ?: [] as $path) {
            $basePath = dirname(dirname($path));

            try {
                $manifest = $parser->parse($basePath);
            } catch (\Throwable) {
                continue;
            }

            $manifests[] = [
                'key' => (string) ($manifest['key'] ?? basename($basePath)),
                'name' => (string) ($manifest['name'] ?? basename($basePath)),
                'is_system' => (bool) ($manifest['is_system'] ?? true),
                'required_features' => array_values((array) ($manifest['required_features'] ?? [])),
            ];
        }

        return $this->manifests = $manifests;
    }

    private function humanize(string $code): string
    {
        $known = [
            'hrm:basic' => 'HRM (Basic)',
            'payments:enabled' => 'Payment Gateway',
            'integration:devices' => 'Device Integrations',
            'integration:zkteco' => 'ZKTeco Integration',
        ];

        if (isset($known[$code])) {
            return $known[$code];
        }

        return ucwords(str_replace([':', '-', '_'], ' ', $code));
    }

    private function categoryForCode(string $code): string
    {
        $prefix = str_contains($code, ':') ? strstr($code, ':', true) : $code;

        return $this->categoryForKey($prefix);
    }

    private function categoryForKey(string $key): string
    {
        $map = [
            'hrm' => 'hr',
            'reports' => 'reporting',
            'accounting' => 'accounting',
            'integrations' => 'integrations',
            'integration-zkteco' => 'integrations',
            'integration' => 'integrations',
            'payments' => 'integrations',
            'payment-gateway' => 'integrations',
            'website' => 'branding',
        ];

        return $map[$key] ?? 'operations';
    }
}
