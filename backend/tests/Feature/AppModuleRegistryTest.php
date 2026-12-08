<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use Database\Seeders\AppModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The seeded registry is single-source and deduped (F1-C): module windows come
 * from manifests (headless module row + `apps:`), the seeder owns shell/system
 * apps, and no two rows share a component.
 */
class AppModuleRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        @unlink(database_path(
            config('tenancy.database.prefix').'tenant-test'.config('tenancy.database.suffix')
        ));

        (new AppModuleSeeder)->run();
    }

    public function test_no_two_rows_share_a_component_name(): void
    {
        $duplicates = AppModule::query()
            ->whereNotNull('component_name')
            ->select('component_name')
            ->groupBy('component_name')
            ->havingRaw('count(*) > 1')
            ->pluck('component_name');

        $this->assertTrue(
            $duplicates->isEmpty(),
            'Duplicate component_name rows: '.$duplicates->implode(', '),
        );
    }

    public function test_module_rows_are_headless_and_windows_carry_a_component(): void
    {
        $module = AppModule::query()->where('key', 'school')->firstOrFail();
        $this->assertNull($module->component_name);
        $this->assertSame('module:school', $module->managed_by);

        $window = AppModule::query()->where('key', 'tenant-school')->firstOrFail();
        $this->assertSame('TenantSchool', $window->component_name);
        $this->assertSame('school', $window->module_key);
    }

    public function test_integrations_module_row_is_not_a_window(): void
    {
        $module = AppModule::query()->where('key', 'integrations')->firstOrFail();
        $this->assertNull($module->component_name);

        $window = AppModule::query()->where('key', 'company-integrations-devices')->firstOrFail();
        $this->assertSame('IntegrationsDevices', $window->component_name);
    }

    public function test_windows_scope_excludes_headless_rows(): void
    {
        $this->assertNull(AppModule::query()->windows()->where('key', 'school')->first());
        $this->assertNotNull(AppModule::query()->windows()->where('key', 'tenant-school')->first());
    }

    public function test_seeder_owns_system_apps_and_central_admin_windows_exist(): void
    {
        $this->assertSame('seeder', AppModule::query()->where('key', 'settings')->value('managed_by'));

        foreach (['app-modules', 'company-categories'] as $key) {
            $row = AppModule::query()->where('key', $key)->firstOrFail();
            $this->assertContains('central', $row->realms);
            $this->assertSame('seeder', $row->managed_by);
        }
    }
}
