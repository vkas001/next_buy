<?php

namespace App\Console\Commands;

use App\Models\CentralCompanyDomain;
use App\Models\Company;
use App\Models\CompanyAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\CompanyDatabaseManager;
use App\Services\Tenancy\TenantDatabaseManager;
use Database\Seeders\AppModuleSeeder;
use Database\Seeders\CentralRolePermissionSeeder;
use Database\Seeders\CentralUserSeeder;
use Database\Seeders\CompanyTypeSeeder;
use Database\Seeders\DashboardWidgetSeeder;
use Database\Seeders\ModuleCategorySeeder;
use Database\Seeders\PackageSeeder;
use Database\Seeders\PartyTypeSeeder;
use Database\Seeders\ReportDefinitionSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Rebuild the E2E test environment from a clean slate.
 *
 * Deletes every existing tenant (dropping tenant + company databases), clears
 * the central domain tables, re-runs the central seeders, seeds the three
 * demo tenants (tenant1..tenant3 on *.ibiz2.test) with their companies via
 * TenantSeeder, provisions management users with known credentials, and binds
 * the company1..company5.ibiz2.test subdomains to the seeded companies.
 *
 * Do NOT run against production data.
 */
class SeedCleanTestEnvironment extends Command
{
    protected $signature = 'seed:test-environment {--force : Skip the destructive confirmation prompt}';

    protected $description = 'Clean-seed the E2E test environment (deletes all tenants/companies/domains first).';

    public function __construct(
        protected TenantDatabaseManager $tenantDatabaseManager,
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        // Full environment rebuild: drops every tenant/company DB, re-migrates
        // and re-seeds them. Lift the limit (a nested TenantSeeder call can
        // otherwise re-impose a lower one), since this is deliberate CLI
        // tooling that streams progress to the console.
        set_time_limit(0);

        // This is CLI-only dev tooling — no realtime frontend is attached. If
        // Reverb isn't running, broadcasting the provisioning events throws
        // (PusherBroadcaster connection error) and aborts the whole rebuild.
        // No-op them so `composer fresh` works standalone.
        config(['broadcasting.default' => 'null']);

        if (! $this->option('force')) {
            $this->warn('This deletes ALL tenants, their databases, domains and company domains.');
            if (! $this->confirm('Continue?', true)) {
                return self::FAILURE;
            }
        }

        $this->destroyAllTenants();

        $this->info('Clearing central domain tables...');
        DB::table('domains')->truncate();
        DB::table('company_domains')->truncate();

        // Auth sessions live in the central `user_sessions` table and survive
        // tenant deletion — clear them so re-seeding starts with no active
        // sessions (otherwise every first login hits the 409 replace flow).
        if (Schema::hasTable('user_sessions')) {
            DB::table('user_sessions')->truncate();
        }

        $this->info('Seeding central packages, roles and users...');
        foreach ([
            PackageSeeder::class,
            // Category-driven catalog: app registry, category→module bundles,
            // party types + field config, report tree and dashboard widgets.
            // These live in the central DB and MUST be seeded before tenants
            // and companies are provisioned so category defaults resolve.
            AppModuleSeeder::class,
            ModuleCategorySeeder::class,
            CompanyTypeSeeder::class,
            PartyTypeSeeder::class,
            ReportDefinitionSeeder::class,
            DashboardWidgetSeeder::class,
            CentralRolePermissionSeeder::class,
            CentralUserSeeder::class,
        ] as $seeder) {
            Artisan::call('db:seed', ['--class' => $seeder, '--force' => true], $this->output->getOutput());
        }

        $this->info('Seeding demo tenants and companies...');
        // Pass this command's output through so TenantSeeder's live progress
        // bar (tenant/company DB provisioning) renders on the console instead
        // of being swallowed by Artisan's default buffered output.
        Artisan::call('db:seed', ['--class' => TenantSeeder::class, '--force' => true], $this->output->getOutput());

        $this->seedTenantManagementUsers();
        $this->seedCompanyDomains();

        // Dev convenience (config/modules.php → dev_install_all): install every
        // plugin module in packages/modules/* for all tenants + companies —
        // migrations, permissions, module seeders and install rows in one pass.
        if ($this->devInstallAll()) {
            $this->installAllPluginModules();
        }

        $this->info('Environment seeded. Central admin: superadmin@central.com / password (or admin@central.com / password).');

        return self::SUCCESS;
    }

    /**
     * Whether dev auto-install is on: the flag must be enabled AND the app
     * must not be running in production.
     */
    protected function devInstallAll(): bool
    {
        return (bool) config('modules.dev_install_all') && ! app()->isProduction();
    }

    /**
     * Run `module:install {key} --force-features` for every discovered plugin
     * module. --force-features skips the package feature gate so demo tenants
     * (basic/standard/premium) get every module regardless of their package;
     * module:install already defaults to all active tenants + all companies.
     */
    protected function installAllPluginModules(): void
    {
        $moduleKeys = [];

        foreach (glob(base_path('packages/modules/*/payloads/module.yaml')) ?: [] as $manifestPath) {
            $key = basename(dirname(dirname($manifestPath)));

            if ($key !== '') {
                $moduleKeys[] = $key;
            }
        }

        if ($moduleKeys === []) {
            $this->warn('No plugin modules found under packages/modules — skipping dev install.');

            return;
        }

        $this->info('Dev install-all: installing '.count($moduleKeys).' plugin module(s)...');

        $bar = $this->output->createProgressBar(count($moduleKeys));
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%%  %message%');
        $bar->setMessage('Installing modules...');
        $bar->setRedrawFrequency(1);
        $bar->start();

        foreach ($moduleKeys as $key) {
            $exitCode = Artisan::call('module:install', [
                'key' => $key,
                '--force-features' => true,
            ]);

            $bar->setMessage("Module [{$key}]");

            if ($exitCode !== 0) {
                $bar->clear();
                $this->warn("  Module [{$key}] install failed (exit {$exitCode}).");
                $bar->display();
            }

            $bar->advance();
        }

        $bar->setMessage('Modules installed.');
        $bar->finish();
        $this->newLine();
    }

    /**
     * Delete every tenant: drop company databases, drop the tenant database,
     * then delete the record (removes its domains).
     */
    protected function destroyAllTenants(): void
    {
        foreach (Tenant::query()->get() as $tenant) {
            $this->info("Deleting tenant [{$tenant->id}]...");

            tenancy()->initialize($tenant);
            try {
                foreach (Company::query()->get() as $company) {
                    try {
                        $this->companyDatabaseManager->drop((int) $company->id, $tenant->id);
                    } catch (\Throwable $e) {
                        $this->warn("Could not drop company DB: {$e->getMessage()}");
                    }
                }
            } finally {
                config(['tenant.company_id' => null]);
                tenancy()->end();
            }

            // Drop the tenant DB (may not exist — catch 1008 / 1049).
            try {
                $this->tenantDatabaseManager->drop($tenant->id);
            } catch (\Throwable $e) {
                $this->warn("Could not drop tenant DB: {$e->getMessage()}");
            }

            // Suppress TenantDeleted event so stancl does not try to drop the
            // (already dropped) database a second time.
            Tenant::withoutEvents(fn () => $tenant->delete());
        }
    }

    /**
     * Each tenant gets a management user (admin@<tenant>.test / password123)
     * that can manage all companies, bound to its first company with the
     * Super Admin role.
     */
    protected function seedTenantManagementUsers(): void
    {
        foreach (Tenant::query()->get() as $tenant) {
            tenancy()->initialize($tenant);
            try {
                $firstCompany = Company::query()->orderBy('id')->first();
                if (! $firstCompany) {
                    $this->warn("Tenant [{$tenant->id}] has no companies — skipping management user.");

                    continue;
                }

                $role = Role::query()->where('name', 'Super Admin')->where('guard_name', 'api')->first();
                if (! $role) {
                    $this->warn("Tenant [{$tenant->id}] has no Super Admin role.");

                    continue;
                }

                // updateOrCreate resets name/username/password on re-seed, so a
                // stale tenant DB (or a manual password change) can never keep
                // the environment off the documented credentials.
                $user = User::query()->updateOrCreate(
                    ['email' => "admin@{$tenant->id}.test"],
                    [
                        'name' => "{$tenant->name} Admin",
                        'username' => "admin.{$tenant->id}",
                        'password' => 'password123',
                        'is_active' => true,
                        'can_manage_all_companies' => true,
                    ]
                );

                // The `hashed` cast does not re-hash on update when the value
                // is unchanged in some driver paths — force a fresh hash so
                // the documented password is always correct after seeding.
                if (! Hash::check('password123', $user->password)) {
                    $user->forceFill(['password' => Hash::make('password123')])->save();
                }

                $user->syncRoles([$role->id]);

                CompanyAssignment::updateOrCreate(
                    ['user_id' => $user->id, 'company_id' => $firstCompany->id],
                    ['role_id' => $role->id, 'is_default' => true]
                );

                $this->info("Management user for [{$tenant->id}]: admin@{$tenant->id}.test / password123");
            } finally {
                config(['tenant.company_id' => null]);
                tenancy()->end();
            }
        }
    }

    /**
     * Bind the company1..company5.ibiz2.test subdomains to the seeded
     * companies (central `company_domains` — the routing source of truth).
     */
    protected function seedCompanyDomains(): void
    {
        $mapping = [
            'company1.ibiz2.test' => ['tenant1', 'Himalayan Traders'],
            'company2.ibiz2.test' => ['tenant1', 'Everest Retail Pvt. Ltd.'],
            'company3.ibiz2.test' => ['tenant2', 'Pokhara Enterprises'],
            'company4.ibiz2.test' => ['tenant2', 'Butwal Trade House'],
            'company5.ibiz2.test' => ['tenant3', 'Dharan Manufacturing'],
            // Dev *.localhost twins — reachable via npm run dev without Herd.
            'company1.localhost' => ['tenant1', 'Himalayan Traders'],
            'company2.localhost' => ['tenant1', 'Everest Retail Pvt. Ltd.'],
            'company3.localhost' => ['tenant2', 'Pokhara Enterprises'],
            'company4.localhost' => ['tenant2', 'Butwal Trade House'],
            'company5.localhost' => ['tenant3', 'Dharan Manufacturing'],
        ];

        foreach ($mapping as $domain => [$tenantId, $companyName]) {
            $tenant = Tenant::find($tenantId);
            if (! $tenant) {
                $this->warn("Tenant [{$tenantId}] missing for domain [{$domain}].");

                continue;
            }

            tenancy()->initialize($tenant);
            try {
                $company = Company::query()->where('name', $companyName)->first();
                if (! $company) {
                    $this->warn("Company [{$companyName}] not found in [{$tenantId}].");

                    continue;
                }

                CentralCompanyDomain::updateOrCreate(
                    ['domain' => $domain],
                    ['tenant_id' => $tenantId, 'company_id' => $company->id]
                );

                $this->info("Bound [{$domain}] -> {$tenantId} / {$companyName} (company {$company->id}).");
            } finally {
                tenancy()->end();
            }
        }
    }
}
