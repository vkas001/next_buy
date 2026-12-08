<?php

namespace Database\Seeders;

use App\Services\AccessControl\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'Super Admin',
            'Admin',
            'User',
        ];
        foreach ($roles as $roleName) {
            Role::updateOrCreate(
                ['name' => $roleName],
                ['guard_name' => 'api']
            );
        }

        $legacyPermissions = [
            'manage users',
            'manage roles',
            'view reports',
            'manage-companies',
            'view-companies',
            'manage-company-settings',
        ];

        $allPermissionNames = array_unique(array_merge(
            $legacyPermissions,
            PermissionRegistry::all(),
        ));

        foreach ($allPermissionNames as $name) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['guard_name' => 'api']
            );
        }

        $superAdmin = Role::whereName('Super Admin')->first();
        $admin = Role::whereName('Admin')->first();
        $user = Role::whereName('User')->first();

        $superAdmin->syncPermissions(array_merge(
            PermissionRegistry::superAdminPermissions(),
            $legacyPermissions,
        ));

        $admin->syncPermissions(array_merge(
            PermissionRegistry::adminPermissions(),
            ['manage-companies', 'manage-company-settings', 'view-companies', 'view reports', 'manage users'],
        ));

        $user->syncPermissions(array_merge(
            PermissionRegistry::userPermissions(),
            ['view-companies', 'view reports'],
        ));
    }
}
