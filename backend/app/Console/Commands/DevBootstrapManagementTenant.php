<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Throwable;

class DevBootstrapManagementTenant extends Command
{
    protected $signature = 'dev:bootstrap-management-tenant
                            {--id=manjushree : Tenant ID}
                            {--name=Manjushree Group : Tenant/company display name}
                            {--admin=superadmin : Admin username}
                            {--password=password : Admin password}
                            {--email=superadmin@tenant.com : Admin email}';

    protected $description = 'Create/recreate a management-user fixture: tenant, company DB, branch, FY, owner admin with company assignment';

    public function handle(): int
    {
        $tenantId = (string) $this->option('id');
        $name = (string) $this->option('name');
        $username = (string) $this->option('admin');
        $password = (string) $this->option('password');
        $email = (string) $this->option('email');

        $package = Package::first();
        if (! $package) {
            $this->error('No package found. Run DatabaseSeeder first.');

            return self::FAILURE;
        }

        // Drop orphaned company databases from previous fresh runs so
        // re-provisioning never collides on ibiz_<tenant>_c<id>. Alias the
        // column explicitly Ã¢â‚¬â€ MariaDB reports SCHEMA_NAME in upper case and
        // pluck('schema_name') would otherwise yield nulls.
        $orphans = collect(DB::select(
            "SELECT SCHEMA_NAME AS schema_name FROM information_schema.schemata
             WHERE schema_name LIKE 'ibiz\\_%\\_c%' AND schema_name <> DATABASE()"
        ))->pluck('schema_name')->filter();
        foreach ($orphans as $schemaName) {
            DB::statement("DROP DATABASE IF EXISTS `{$schemaName}`");
            $this->line("Dropped orphan database: {$schemaName}");
        }

        // composer fresh wipes the central tenants rows but leaves the
        // physical tenant database behind Ã¢â‚¬â€ recreate would collide with it.
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $tenantId)) {
            $this->error('Invalid tenant id.');

            return self::FAILURE;
        }
        DB::statement('DROP DATABASE IF EXISTS `'.config('tenancy.database.prefix').$tenantId.config('tenancy.database.suffix').'`');
        Tenant::whereKey($tenantId)->delete();

        $tenant = Tenant::updateOrCreate(
            ['id' => $tenantId],
            [
                'package_id' => $package->id,
                'package_expires_at' => now()->addYear(),
                'is_active' => true,
                'max_users' => 25,
                'max_companies' => 5,
                'max_storage_mb' => 1024,
                'name' => $name,
            ]
        );
        if ($tenant->domains()->count() === 0) {
            $tenant->domains()->create(['domain' => "{$tenantId}.".env('CENTRAL_DOMAIN', '127.0.0.1:8000')]);
            $tenant->domains()->create(['domain' => $tenantId.'.localhost']);
        }

        tenancy()->initialize($tenant);

        try {
            $manager = app(CompanyDatabaseManager::class);

            $company = Company::firstOrCreate(['name' => $name], ['date_type' => 'BS']);

            // Provision the company's own database (branch/FY/accounting
            // tables live there, not in the tenant DB).
            $manager->provision((int) $company->id, (string) $tenant->id, $company->name);
            $manager->setCompanyConnection((int) $company->id, (string) $tenant->id);

            Branch::firstOrCreate(
                ['name' => 'Head Office'],
                ['is_main' => true, 'is_active' => true]
            );

            $year = (int) now()->format('Y') + 57;
            FiscalYear::firstOrCreate(
                ['code' => "{$year}/".($year + 1)],
                [
                    'rank' => 1,
                    'name' => "FY {$year}/".($year + 1),
                    'start_date' => now()->subMonths(3)->toDateString(),
                    'end_date' => now()->addMonths(9)->toDateString(),
                    'is_current' => true,
                    'allow_entry' => true,
                    'is_active' => true,
                ]
            );

            $role = Role::query()->where('name', 'Super Admin')->whereIn('guard_name', ['web', 'api'])
                ->orderByRaw("CASE guard_name WHEN 'web' THEN 0 WHEN 'api' THEN 1 ELSE 2 END")->first();

            $user = User::updateOrCreate(
                ['username' => $username],
                [
                    'name' => 'Tenant Owner',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'is_active' => true,
                    'can_manage_all_companies' => true,
                ]
            );
            if ($role) {
                $user->syncRoles([$role]);
            }
            $user->companyAssignments()->updateOrCreate(
                ['company_id' => $company->id],
                ['role_id' => $role?->id ?? 0]
            );

            $this->info('Management fixture ready:');
            $this->line("  tenant={$tenant->id} company=#{$company->id}");
            $this->line("  login: {$username} / {$password}");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Bootstrap failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            tenancy()->end();
        }
    }
}
