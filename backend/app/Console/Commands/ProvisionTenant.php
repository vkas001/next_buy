<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class ProvisionTenant extends Command
{
    protected $signature = 'tenants:provision-default';

    protected $description = 'Provision all default tenants with company, branch, fiscal year, and admin user';

    public function handle(): int
    {
        $tenants = Tenant::where('is_active', true)->get();

        if ($tenants->isEmpty()) {
            $this->warn('No active tenants found.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $this->info("Provisioning tenant: {$tenant->id}...");

            tenancy()->initialize($tenant);

            try {
                $company = Company::first();
                if (! $company) {
                    $company = Company::create([
                        'name' => $tenant->name,
                        'date_type' => 'AD',
                    ]);
                    $this->line("  Created company: {$company->name}");
                } else {
                    $this->line("  Company already exists: {$company->name}");
                }

                $branch = Branch::first();
                if (! $branch) {
                    Branch::create([
                        'name' => 'Head Office',
                        'is_main' => true,
                        'is_active' => true,
                    ]);
                    $this->line('  Created default branch: Head Office');
                }

                $fiscalYear = FiscalYear::first();
                if (! $fiscalYear) {
                    FiscalYear::create([
                        'rank' => 1,
                        'name' => 'FY 2082/83',
                        'code' => 'FY2082/83',
                        'start_date' => now()->subYear(),
                        'end_date' => now()->addYear(),
                        'is_current' => true,
                        'allow_entry' => true,
                        'is_active' => true,
                    ]);
                    $this->line('  Created default fiscal year: FY 2082/83');
                }

                $user = User::where('email', 'superadmin@tenant.com')->first();
                if (! $user) {
                    $user = User::create([
                        'name' => 'Super Admin',
                        'username' => 'superadmin',
                        'email' => 'superadmin@tenant.com',
                        'password' => Hash::make('password'),
                        'is_active' => true,
                        'can_manage_all_companies' => true,
                    ]);

                    $role = Role::query()
                        ->where('name', 'Super Admin')
                        ->whereIn('guard_name', ['web', 'api'])
                        ->orderByRaw("CASE guard_name WHEN 'web' THEN 0 WHEN 'api' THEN 1 ELSE 2 END")
                        ->first();

                    if ($role) {
                        $user->syncRoles([$role]);
                        $user->companyAssignments()->create([
                            'company_id' => $company->id,
                            'role_id' => $role->id,
                        ]);
                    }
                    $this->line('  Created admin user: superadmin / password');
                } else {
                    $user->forceFill(['can_manage_all_companies' => true])->save();
                    $this->line('  Admin user already exists');
                }

                $this->info("  Tenant {$tenant->id} provisioned successfully.");
            } catch (\Throwable $e) {
                $this->error("  Failed to provision {$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }
}
