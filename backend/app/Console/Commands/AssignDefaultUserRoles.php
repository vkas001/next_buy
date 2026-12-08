<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

class AssignDefaultUserRoles extends Command
{
    protected $signature = 'tenant:assign-default-roles {--tenant= : Tenant ID to repair} {--role=User : Role name to assign}';

    protected $description = 'Assign the default role to tenant users that have no roles.';

    public function handle(): int
    {
        $roleName = (string) $this->option('role');

        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $role = Role::where('name', $roleName)->first();

                if (! $role) {
                    $this->error("[{$tenant->id}] Role [{$roleName}] does not exist.");
                    tenancy()->end();

                    continue;
                }

                $users = User::whereDoesntHave('roles')->get();
                $count = 0;

                foreach ($users as $user) {
                    $user->assignRole($role);
                    $count++;
                }

                $this->info("[{$tenant->id}] Assigned {$roleName} role to {$count} user(s).");
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }
}
