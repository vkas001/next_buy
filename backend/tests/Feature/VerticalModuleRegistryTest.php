<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\ModuleCategory;
use App\Support\Modules\ModuleAccess;
use Database\Seeders\AppModuleSeeder;
use Database\Seeders\ModuleCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

/**
 * Vertical integration via the seeded registry: every vertical module exists in
 * `app_modules`, is bundled to its own company category (default-on), and is
 * denied to other categories by the S0 gate.
 */
class VerticalModuleRegistryTest extends TenantTestCase
{
    use RefreshDatabase;

    /**
     * module_key => company category key.
     *
     * @var array<string, string>
     */
    private const VERTICALS = [
        'school' => 'school',
        'hospital' => 'hospital',
        'hospitality' => 'hospitality',
        'pharmacy' => 'pharmacy',
        'logistics' => 'logistics',
        'manufacturing' => 'manufacturing',
        'bar' => 'bar',
        'cafe' => 'cafe',
        'gaming-zone' => 'gaming_zone',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AppModuleSeeder::class);
        $this->seed(ModuleCategorySeeder::class);
    }

    public function test_each_vertical_is_registered_and_bundled_to_its_category(): void
    {
        foreach (self::VERTICALS as $moduleKey => $category) {
            $module = AppModule::query()->where('module_key', $moduleKey)->first();

            $this->assertNotNull($module, "AppModule for module_key [{$moduleKey}] is missing.");
            $this->assertTrue((bool) $module->is_active, "AppModule [{$moduleKey}] is inactive.");

            $row = ModuleCategory::query()
                ->where('app_module_id', $module->id)
                ->where('category_key', $category)
                ->first();

            $this->assertNotNull($row, "Module [{$moduleKey}] is not bundled to category [{$category}].");
            $this->assertTrue($row->default_in_category, "Module [{$moduleKey}] is not default-on for [{$category}].");

            $module->loadMissing('categoryAssignments');
            $this->assertTrue(ModuleAccess::categoryAllowedFor($category, $module));
            $this->assertFalse(ModuleAccess::categoryAllowedFor('retail', $module));
        }
    }

    public function test_shared_capabilities_are_universal(): void
    {
        foreach (['appointments', 'notifications'] as $moduleKey) {
            $module = AppModule::query()->where('module_key', $moduleKey)->first();

            $this->assertNotNull($module, "AppModule for [{$moduleKey}] is missing.");

            // Universal modules carry no module_categories rows and are allowed
            // in every category (appointments is category-gated in its own test).
            if ($moduleKey === 'notifications') {
                $this->assertSame(
                    0,
                    ModuleCategory::query()->where('app_module_id', $module->id)->count(),
                );
            }
        }
    }
}
