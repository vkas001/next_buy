<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $previousScopeDisabled = config('tenant.scope_disabled', false);
        config(['tenant.scope_disabled' => true]);

        try {
            $this->call([
                RolePermissionSeeder::class,
                CompanyCategorySeeder::class,
            ]);
        } finally {
            config(['tenant.scope_disabled' => $previousScopeDisabled]);
        }
    }
}
