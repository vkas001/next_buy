<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CentralUserSeeder extends Seeder
{
    /**
     * Run the database seeds for central application.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@central.com'],
            [
                'name' => 'Central Super Admin',
                'password' => bcrypt('password'),
            ]
        );

        $this->assignCentralRole($superAdmin, 'Central Super Admin');

        $this->command->info("Created central user: {$superAdmin->name} with email: {$superAdmin->email}");

        $admin = User::firstOrCreate(
            ['email' => 'admin@central.com'],
            [
                'name' => 'Central Admin',
                'password' => bcrypt('password'),
            ]
        );

        $this->assignCentralRole($admin, 'Central Admin');

        $this->command->info("Created central user: {$admin->name} with email: {$admin->email}");

        $manager = User::firstOrCreate(
            ['email' => 'manager@central.com'],
            [
                'name' => 'Central Manager',
                'password' => bcrypt('password'),
            ]
        );

        $this->assignCentralRole($manager, 'Central Manager');

        $this->command->info("Created central user: {$manager->name} with email: {$manager->email}");

        for ($i = 1; $i <= 10; $i++) {
            $user = User::firstOrCreate(
                ['email' => "user{$i}@central.com"],
                [
                    'name' => "User {$i}",
                    'password' => bcrypt('password'),
                ]
            );

            $this->assignCentralRole($user, 'Central Admin');

            $this->command->info("Created central user: {$user->name} with email: {$user->email}");
        }
    }

    private function assignCentralRole(User $user, string $roleName): void
    {
        $role = Role::query()
            ->where('name', $roleName)
            ->where('guard_name', 'api')
            ->firstOrFail();

        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }
    }
}
