<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\ModuleCategory;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Tenancy\TenantProvisioningService;
use App\Support\Modules\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TenantTestCase;

/**
 * S0 — category-driven module enablement: the category gate predicate, the
 * provisioning defaults, and soft manifest dependencies.
 */
class SchoolCategoryEnablementTest extends TenantTestCase
{
    use RefreshDatabase;

    private function module(string $key, array $attributes = []): AppModule
    {
        return AppModule::create(array_merge([
            'key' => $key,
            'module_key' => $key,
            'display_name' => $key,
            'component_name' => ucfirst($key),
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
        ], $attributes));
    }

    private function restrict(AppModule $module, string $category, bool $default = true): void
    {
        ModuleCategory::create([
            'app_module_id' => $module->id,
            'category_key' => $category,
            'default_in_category' => $default,
        ]);
    }

    public function test_category_predicate_allows_universal_and_restricted_members_only(): void
    {
        $universal = $this->module('masters-x');
        $edu = $this->module('academics');
        $this->restrict($edu, 'school');

        $edu->loadMissing('categoryAssignments');
        $universal->loadMissing('categoryAssignments');

        $this->assertTrue(ModuleAccess::categoryAllowedFor('school', $edu));
        $this->assertTrue(ModuleAccess::categoryAllowedFor('hospital', $universal));
        $this->assertFalse(ModuleAccess::categoryAllowedFor('hospital', $edu));
        // A null category is unrestricted (the gate constrains declared categories).
        $this->assertTrue(ModuleAccess::categoryAllowedFor(null, $edu));
    }

    public function test_provisioning_seeds_category_default_modules_idempotently(): void
    {
        $academics = $this->module('academics');
        $students = $this->module('students');
        $optIn = $this->module('library-store');
        $this->restrict($academics, 'school');
        $this->restrict($students, 'school');
        $this->restrict($optIn, 'school', default: false);

        $service = app(TenantProvisioningService::class);

        $created = $service->installCategoryDefaultsForCompany($this->tenant->id, $this->company->id, 'school');
        $this->assertSame(2, $created);

        foreach ([$academics, $students] as $module) {
            $this->assertDatabaseHas('installed_app_modules', [
                'tenant_id' => $this->tenant->id,
                'app_module_id' => $module->id,
                'status' => 'enabled',
            ]);
        }

        // Opt-in module (default_in_category = false) is NOT installed.
        $this->assertDatabaseMissing('installed_app_modules', [
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $optIn->id,
        ]);

        // Idempotent.
        $this->assertSame(0, $service->installCategoryDefaultsForCompany($this->tenant->id, $this->company->id, 'school'));

        // A null category installs nothing.
        $this->assertSame(0, $service->installCategoryDefaultsForCompany($this->tenant->id, $this->company->id, null));
    }

    public function test_missing_requires_reports_uninstalled_required_modules(): void
    {
        $academics = $this->module('academics');
        $lms = $this->module('lms', ['requires' => ['academics']]);

        $this->assertSame(['academics'], $lms->missingRequires($this->tenant->id));

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $academics->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $this->assertSame([], $lms->fresh()->missingRequires($this->tenant->id));
    }

    public function test_manifest_parser_accepts_and_validates_requires_suggests(): void
    {
        $dir = sys_get_temp_dir().'/ibiz-mod-'.uniqid();
        mkdir($dir.'/payloads', 0777, true);

        $write = function (string $yaml) use ($dir): void {
            file_put_contents($dir.'/payloads/module.yaml', $yaml);
        };

        $base = <<<'YAML'
        key: sample
        name: Sample
        component_name: SampleMain
        realms: [company]
        version: 1.0.0
        table_prefixes: [sample_]
        YAML;

        $parser = app(ModuleManifestParser::class);

        $write($base."\nrequires: [academics]\nsuggests: [communication]\n");
        $manifest = $parser->parse($dir);
        $this->assertSame(['academics'], $manifest['requires']);
        $this->assertSame(['communication'], $manifest['suggests']);

        $write($base."\nrequires: [INVALID KEY]\n");
        $this->expectException(ValidationException::class);
        $parser->parse($dir);
    }
}
