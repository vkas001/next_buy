<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\ModuleCategory;
use Database\Seeders\ModuleCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

/**
 * D4 — category → module bundle matrix: which shared modules each category
 * gets by default, which are opt-in, and which stay universal.
 */
class CategoryBundleTest extends TenantTestCase
{
    use RefreshDatabase;

    private function module(string $key): AppModule
    {
        return AppModule::create([
            'key' => $key,
            'module_key' => $key,
            'display_name' => ucfirst($key),
            'component_name' => ucfirst($key),
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['sales', 'inventory', 'appointments', 'purchase', 'masters'] as $key) {
            $this->module($key);
        }

        $this->seed(ModuleCategorySeeder::class);
    }

    private function row(string $moduleKey, string $category): ?ModuleCategory
    {
        $app = AppModule::query()->where('key', $moduleKey)->firstOrFail();

        return ModuleCategory::query()
            ->where('app_module_id', $app->id)
            ->where('category_key', $category)
            ->first();
    }

    public function test_goods_verticals_default_on_sales_and_inventory(): void
    {
        $this->assertTrue($this->row('sales', 'pharmacy')?->default_in_category);
        $this->assertTrue($this->row('inventory', 'pharmacy')?->default_in_category);
        $this->assertTrue($this->row('inventory', 'logistics')?->default_in_category);
    }

    public function test_leisure_verticals_get_sales_but_opt_in_inventory(): void
    {
        $this->assertTrue($this->row('sales', 'hospitality')?->default_in_category);
        $this->assertTrue($this->row('appointments', 'hospitality')?->default_in_category);

        // Inventory is offered but not bundled by default.
        $inventory = $this->row('inventory', 'hospitality');
        $this->assertNotNull($inventory);
        $this->assertFalse($inventory->default_in_category);
    }

    public function test_cafe_defaults_on_sales_and_inventory_but_opts_in_appointments(): void
    {
        $this->assertTrue($this->row('sales', 'cafe')?->default_in_category);
        $this->assertTrue($this->row('inventory', 'cafe')?->default_in_category);

        $appointments = $this->row('appointments', 'cafe');
        $this->assertNotNull($appointments);
        $this->assertFalse($appointments->default_in_category);
    }

    public function test_school_opts_in_sales_and_has_no_appointments_row(): void
    {
        $this->assertFalse($this->row('sales', 'school')?->default_in_category);
        $this->assertFalse($this->row('inventory', 'school')?->default_in_category);
        $this->assertNull($this->row('appointments', 'school'));
    }

    public function test_universal_modules_have_no_category_rows(): void
    {
        foreach (['purchase', 'masters'] as $key) {
            $app = AppModule::query()->where('key', $key)->firstOrFail();
            $this->assertSame(0, ModuleCategory::query()->where('app_module_id', $app->id)->count());
        }
    }
}
