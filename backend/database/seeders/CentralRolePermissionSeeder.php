<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CentralRolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds for central application.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'api';

        // Create roles for central application
        $superAdmin = Role::updateOrCreate(['name' => 'Central Super Admin'], ['guard_name' => $guard]);
        $admin = Role::updateOrCreate(['name' => 'Central Admin'], ['guard_name' => $guard]);
        $manager = Role::updateOrCreate(['name' => 'Central Manager'], ['guard_name' => $guard]);

        // Create permissions for central application
        $permissions = [
            'manage tenants',
            'view tenants',
            'create tenants',
            'edit tenants',
            'delete tenants',
            'manage central users',
            'view central users',
            'manage system settings',
            'view analytics',
            // Canonical route-guard permission names (see routes/api.php)
            'central_users:view',
            'central_users:manage',
            'central_users:assign_roles',
            'central_users:assign_permissions',
            'central_roles:view',
            'central_roles:manage',
            'central_roles:assign_permissions',
            'permissions:view',
            'subscriptions:view',
            'purchase_transactions:view',
            'integration:definition:view',
            'company_types:view',
            'company_types:manage',
            'packages:view',
            'packages:manage',
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(['name' => $permission], ['guard_name' => $guard]);
        }

        // Assign all permissions to Super Admin
        $superAdmin->syncPermissions(Permission::where('guard_name', $guard)->get());

        // Assign specific permissions to Admin
        $admin->syncPermissions([
            'view tenants',
            'create tenants',
            'edit tenants',
            'view central users',
            'view analytics',
            'central_users:view',
            'central_users:manage',
            'central_users:assign_roles',
            'central_users:assign_permissions',
            'central_roles:view',
            'central_roles:manage',
            'central_roles:assign_permissions',
            'permissions:view',
            'subscriptions:view',
            'purchase_transactions:view',
            'integration:definition:view',
            'company_types:view',
            'company_types:manage',
            'packages:view',
            'packages:manage',
        ]);

        // Assign limited permissions to Manager
        $manager->syncPermissions([
            'view tenants',
            'view central users',
            'view analytics',
            'central_users:view',
            'central_roles:view',
            'permissions:view',
            'subscriptions:view',
            'company_types:view',
            'packages:view',
        ]);

        $this->command->info('Central roles and permissions created successfully.');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
