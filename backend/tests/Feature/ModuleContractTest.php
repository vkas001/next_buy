<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureModuleEnabled;
use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Package;
use App\Models\PackageFeature;
use App\Models\TenantCompanyModule;
use App\Services\Modules\ModuleManifestParser;
use App\Support\Modules\ModuleAccess;
use App\Support\Modules\ModuleDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TenantTestCase;

class ModuleContractTest extends TenantTestCase
{
    use RefreshDatabase;

    protected string $fixtureBase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureBase = database_path('tmp_module_contract');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixtureBase);

        parent::tearDown();
    }

    protected function writeFixtureManifest(array $overrides = []): string
    {
        $base = $this->fixtureBase.'/hrm';
        File::makeDirectory("{$base}/payloads", 0755, true, true);

        File::put("{$base}/payloads/module.yaml", $this->fixtureYaml($overrides));

        return $base;
    }

    protected function fixtureYaml(array $overrides = []): string
    {
        $default = [
            'key' => 'hrm',
            'name' => 'Human Resource Management',
            'component_name' => 'HrmMain',
            'icon' => 'briefcase',
            'realms' => ['company'],
            'version' => '1.2.0',
            'table_prefixes' => ['hrm_'],
            'install_scope' => 'company',
            'required_features' => ['hrm:basic'],
        ];

        $merged = array_merge($default, $overrides);
        $lines = [];

        foreach ($merged as $k => $v) {
            if (is_bool($v)) {
                $lines[] = "{$k}: ".($v ? 'true' : 'false');
            } elseif (is_array($v)) {
                $lines[] = "{$k}:";
                foreach ($v as $item) {
                    $lines[] = "  - {$item}";
                }
            } else {
                $lines[] = "{$k}: {$v}";
            }
        }

        return implode("\n", $lines)."\n";
    }

    // ── Manifest parser ───────────────────────────────────────────────────

    public function test_manifest_parser_validates_and_returns_metadata(): void
    {
        $base = $this->writeFixtureManifest();

        $manifest = app(ModuleManifestParser::class)->parse($base);

        $this->assertSame('hrm', $manifest['key']);
        $this->assertSame('Human Resource Management', $manifest['name']);
        $this->assertSame(['company'], $manifest['realms']);
        $this->assertSame(['hrm_'], $manifest['table_prefixes']);
    }

    public function test_manifest_parser_rejects_invalid_module(): void
    {
        $base = $this->writeFixtureManifest(['realms' => ['company', 'nope']]);

        $this->expectException(ValidationException::class);

        app(ModuleManifestParser::class)->parse($base);
    }

    public function test_manifest_parser_reads_permissions_yaml(): void
    {
        $base = $this->writeFixtureManifest();
        File::makeDirectory("{$base}/payloads", 0755, true, true);
        File::put("{$base}/payloads/permissions.yaml", "permissions:\n  - hrm:employee:view\n  - hrm:employee:create\n");

        $permissions = app(ModuleManifestParser::class)->parsePermissions($base);

        $this->assertSame(['hrm:employee:view', 'hrm:employee:create'], $permissions);
    }

    public function test_manifest_parser_accepts_relative_bundle_url(): void
    {
        $base = $this->writeFixtureManifest([
            // Relative CDN path (plan: manifests store relative, API resolves
            // against PACKAGES_CDN_URL) — must pass validation unchanged.
            'bundle_url' => 'modules/hrm/1.2.0/bundle.js',
        ]);

        $manifest = app(ModuleManifestParser::class)->parse($base);

        $this->assertSame('modules/hrm/1.2.0/bundle.js', $manifest['bundle_url']);
    }

    // ── needsMigrations ───────────────────────────────────────────────────

    public function test_needs_migrations_returns_false_when_marker_table_exists(): void
    {
        $module = AppModule::create([
            'key' => 'hrm',
            'display_name' => 'HRM',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'table_prefixes' => ['hrm_'],
        ]);

        Schema::connection(config('tenancy.database.central_connection', 'central'))
            ->create('hrm_core_marker', function ($table): void {
                $table->id();
            });

        $this->assertFalse(ModuleDatabase::needsMigrations('hrm', config('tenancy.database.central_connection', 'central')));

        Schema::connection(config('tenancy.database.central_connection', 'central'))
            ->drop('hrm_core_marker');
    }

    public function test_needs_migrations_returns_true_when_no_tables_exist(): void
    {
        $module = AppModule::create([
            'key' => 'hrm',
            'display_name' => 'HRM',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'table_prefixes' => ['hrm_'],
        ]);

        $this->assertTrue(ModuleDatabase::needsMigrations('hrm', config('tenancy.database.central_connection', 'central')));
    }

    // ── Middleware: module enabled ──────────────────────────────────────────

    public function test_module_enabled_middleware_allows_enabled_module(): void
    {
        $module = AppModule::create([
            'key' => 'hrm',
            'display_name' => 'HRM',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'status' => 'enabled',
            'installed_at' => now(),
        ]);

        $response = $this->withinTenant(function (): mixed {
            return app(EnsureModuleEnabled::class)
                ->handle(request(), fn ($r) => response('ok'), 'hrm');
        });

        $this->assertSame('ok', $response->getContent());
    }

    public function test_module_enabled_middleware_blocks_missing_module(): void
    {
        $this->expectException(HttpException::class);

        $this->withinTenant(function (): mixed {
            return app(EnsureModuleEnabled::class)
                ->handle(request(), fn ($r) => response('ok'), 'hrm');
        });
    }

    public function test_module_enabled_middleware_blocks_disabled_company_module(): void
    {
        $module = AppModule::create([
            'key' => 'hrm',
            'display_name' => 'HRM',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'status' => 'enabled',
            'installed_at' => now(),
        ]);

        TenantCompanyModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'company_id' => $this->company->id,
            'status' => 'disabled',
        ]);

        $this->expectException(HttpException::class);

        $this->withinTenant(function (): mixed {
            config(['tenant.company_id' => $this->company->id]);
            $request = Request::create('/api/company/hrm', 'GET');
            $request->attributes->set('tenant_company_id', $this->company->id);

            return app(EnsureModuleEnabled::class)
                ->handle($request, fn ($r) => response('ok'), 'hrm');
        });
    }

    // ── Feature gate (decision 21) ─────────────────────────────────────────

    protected function createFeatureModule(array $overrides = []): AppModule
    {
        return AppModule::create(array_merge([
            'key' => 'hrm',
            'display_name' => 'HRM',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'required_features' => ['hrm:basic'],
        ], $overrides));
    }

    public function test_module_access_reports_missing_required_features(): void
    {
        $module = $this->createFeatureModule();

        $missing = ModuleAccess::missingRequiredFeatures($this->tenant, $module);

        $this->assertSame(['hrm:basic'], $missing);
        $this->assertFalse(ModuleAccess::hasRequiredFeatures($this->tenant, $module));
    }

    public function test_module_access_passes_when_package_has_required_features(): void
    {
        $module = $this->createFeatureModule();

        $feature = PackageFeature::create([
            'code' => 'hrm:basic',
            'name' => 'HRM Basic',
            'is_core' => false,
            'is_active' => true,
        ]);

        $package = Package::create([
            'name' => 'premium-test',
            'display_name' => 'Premium Test',
            'price' => 0,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);
        $package->packageFeatures()->attach($feature->id);

        $this->tenant->update([
            'package_id' => $package->id,
            'package_expires_at' => now()->addYear(),
        ]);

        $this->assertTrue(ModuleAccess::hasRequiredFeatures($this->tenant->fresh(), $module));
    }

    public function test_module_enabled_middleware_blocks_when_required_feature_missing(): void
    {
        $module = $this->createFeatureModule();

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'status' => 'enabled',
            'installed_at' => now(),
        ]);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('requires subscription features');

        $this->withinTenant(function (): mixed {
            return app(EnsureModuleEnabled::class)
                ->handle(request(), fn ($r) => response('ok'), 'hrm');
        });
    }
}
