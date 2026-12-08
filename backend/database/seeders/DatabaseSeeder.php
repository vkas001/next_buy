<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed central database
        $this->call([
            PackageSeeder::class,
            AppModuleSeeder::class,
            ModuleCategorySeeder::class,
            PartyTypeSeeder::class,
            ReportDefinitionSeeder::class,
            DashboardWidgetSeeder::class,
            // TenantSeeder::class,
            CentralRolePermissionSeeder::class,
            CentralUserSeeder::class,
        ]);

        // Note: Tenant-specific seeding (RolePermissionSeeder, UserSeeder)
        // is now handled automatically via TenancyServiceProvider when tenants are created
    }
}
