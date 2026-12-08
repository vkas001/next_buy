<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Re-syncs roles and permissions into every tenant and company database.
 *
 * Roles/permissions are only written when a database is provisioned, so any
 * later change to PermissionRegistry (new modules, renamed permissions)
 * leaves already-provisioned tenant/company databases on a stale vocabulary.
 * The mobile client gates modules on registry permission strings, so a stale
 * company database silently hides modules even though the routes and the
 * registry know about them.
 *
 * This command is idempotent: RolePermissionSeeder uses updateOrCreate for
 * permissions and syncPermissions for roles, so running it converges every
 * database onto the current registry.
 */
class SyncDatabasePermissions extends Command
{
    protected $signature = 'permissions:sync-databases
                            {--tenant= : Limit to a single tenant id}
                            {--skip-company-dbs : Only sync tenant databases, not company databases}';

    protected $description = 'Re-sync roles and permissions into tenant and company databases from PermissionRegistry';

    public function handle(CompanyDatabaseManager $companyDatabaseManager): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        $failures = 0;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $this->seedConnection('tenant');
                $this->line(sprintf('  <info>OK</info>   tenant %s', $tenant->id));
            } catch (\Throwable $e) {
                $failures++;
                $this->error(sprintf('  <error>FAIL</error> tenant %s: %s', $tenant->id, $e->getMessage()));
            }

            if ($this->option('skip-company-dbs')) {
                tenancy()->end();

                continue;
            }

            try {
                foreach (Company::all() as $company) {
                    $this->seedCompany($companyDatabaseManager, (int) $company->id, (string) $tenant->id);
                    $this->line(sprintf('  <info>OK</info>   company %s/%d', $tenant->id, $company->id));
                }
            } catch (\Throwable $e) {
                $failures++;
                $this->error(sprintf('  <error>FAIL</error> company %s: %s', $tenant->id, $e->getMessage()));
            } finally {
                tenancy()->end();
            }
        }

        if ($failures > 0) {
            $this->error(sprintf('%d database(s) failed to sync.', $failures));

            return self::FAILURE;
        }

        $this->info('All tenant and company databases synced.');

        return self::SUCCESS;
    }

    /**
     * Seed the given connection with the current role/permission vocabulary.
     */
    protected function seedConnection(string $connection): void
    {
        Artisan::call('db:seed', [
            '--database' => $connection,
            '--class' => RolePermissionSeeder::class,
            '--force' => true,
        ]);
    }

    /**
     * Point the "company" connection at the company database, make it the
     * default (the seeder and the Spatie models resolve the default
     * connection), seed, then restore the previous default.
     */
    protected function seedCompany(CompanyDatabaseManager $manager, int $companyId, string $tenantId): void
    {
        $manager->setCompanyConnection($companyId, $tenantId);

        $previousDefault = Config::get('database.default');

        Config::set([
            'tenant.company_id' => $companyId,
            'database.default' => 'company',
        ]);

        DB::purge('company');

        try {
            $this->seedConnection('company');
        } finally {
            Config::set([
                'database.default' => $previousDefault,
                'tenant.company_id' => null,
            ]);

            DB::purge('company');
        }
    }
}
