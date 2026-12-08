<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AppModule;
use App\Models\ModuleCategory;
use Illuminate\Database\Seeder;

/**
 * Seeds central `module_categories` availability rows — the category → module
 * bundle (D4).
 *
 * A module with NO row in `module_categories` is universal — available in every
 * category. Rows restrict a module (or a whole system-module group via its
 * individual app rows) to specific categories, and flag which of those
 * categories auto-enable the module for a new company (`default_in_category`,
 * honoured by provisioning — S0).
 *
 * A module is matched by either its `key` or its `module_key`, so system-module
 * groups (keyed by group) and standalone modules both resolve. Rows are only
 * created for modules that actually exist, so listing a module before it ships
 * is a no-op.
 */
class ModuleCategorySeeder extends Seeder
{
    /**
     * name => [categoryKey => default_in_category].
     *
     * `true` = bundled by default for that category; `false` = available but
     * opt-in. Only modules that are category-restricted are listed here —
     * universal modules (masters, accounting, tax, reports, parties, hrm,
     * notifications, purchase) get no row and stay available to all.
     *
     * @var array<string, array<string, bool>>
     */
    private const CATEGORY_MATRIX = [
        // Sales documents: core for every commercial vertical; opt-in for school.
        'sales' => [
            'hospital' => true,
            'retail' => true,
            'consultancy' => true,
            'pharmacy' => true,
            'hospitality' => true,
            'cafe' => true,
            'bar' => true,
            'gaming_zone' => true,
            'logistics' => true,
            'manufacturing' => true,
            'factory' => true,
            'school' => false,
        ],

        // Inventory: default for goods verticals; opt-in for service/leisure.
        'inventory' => [
            'hospital' => true,
            'retail' => true,
            'pharmacy' => true,
            'cafe' => true,
            'bar' => true,
            'logistics' => true,
            'manufacturing' => true,
            'factory' => true,
            'hospitality' => false,
            'gaming_zone' => false,
            'school' => false,
        ],

        // Shared appointments/bookings capability (D11): default where the core
        // flow is a booking; opt-in for cafe (walk-in tables).
        'appointments' => [
            'hospital' => true,
            'hospitality' => true,
            'consultancy' => true,
            'bar' => true,
            'gaming_zone' => true,
            'cafe' => false,
        ],

        // Vertical domain modules — restricted to their own category, default-on.
        'school' => ['school' => true],
        'hospital' => ['hospital' => true],
        'hospitality' => ['hospitality' => true],
        'bar' => ['bar' => true],
        'cafe' => ['cafe' => true],
        'gaming-zone' => ['gaming_zone' => true],
        'pharmacy' => ['pharmacy' => true],
        'logistics' => ['logistics' => true],
        'manufacturing' => ['manufacturing' => true],
    ];

    public function run(): void
    {
        $modules = AppModule::query()->get();

        $find = fn (string $name) => $modules->filter(
            fn (AppModule $module): bool => $module->key === $name || $module->module_key === $name
        );

        foreach (self::CATEGORY_MATRIX as $name => $categories) {
            foreach ($find($name) as $app) {
                foreach ($categories as $categoryKey => $default) {
                    ModuleCategory::updateOrCreate(
                        ['app_module_id' => $app->id, 'category_key' => $categoryKey],
                        ['default_in_category' => $default],
                    );
                }
            }
        }
    }
}
