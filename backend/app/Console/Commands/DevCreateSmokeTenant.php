<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Package;
use App\Models\Tenant;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Console\Command;

class DevCreateSmokeTenant extends Command
{
    protected $signature = 'dev:create-smoke-tenant
                            {--fresh : Drop existing tenant DB if exists and recreate}
                            {--provision : Run tenants:provision-default after migration}
                            {--suffix= : Suffix for tenant ID (defaults to random 6 chars)}';

    protected $description = 'Create a disposable smoke-test tenant (local only)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command is for local development only. Aborting.');

            return self::FAILURE;
        }

        $suffix = $this->option('suffix') ?? substr(md5((string) microtime(true)), 0, 6);
        $tenantId = 'smoke_'.$suffix;
        $domainName = $tenantId.'.'.env('CENTRAL_DOMAIN', '127.0.0.1:8000');

        if ($existing = Tenant::find($tenantId)) {
            if ($this->option('fresh')) {
                $this->warn("Tenant [{$tenantId}] exists. Dropping database...");
                try {
                    $existing->database()->manager()->deleteDatabase($existing);
                } catch (\Throwable $e) {
                    $this->warn("Could not drop DB: {$e->getMessage()}");
                }
                $existing->delete();
                $this->info("Dropped tenant [{$tenantId}].");
            } else {
                $this->warn("Tenant [{$tenantId}] already exists. Use --fresh to recreate.");
                $this->outputTenantId($tenantId);

                return self::SUCCESS;
            }
        }

        $package = Package::first();
        if (! $package) {
            $this->error('No package found. Run DatabaseSeeder first.');

            return self::FAILURE;
        }

        $tenant = Tenant::create([
            'id' => $tenantId,
            'package_id' => $package->id,
            'package_expires_at' => now()->addYear(),
            'is_active' => true,
            'max_users' => 5,
            'max_companies' => 1,
            'max_storage_mb' => 500,
            'data' => ['name' => 'Smoke Tenant '.$suffix],
        ]);

        $tenant->domains()->create(['domain' => $domainName]);
        $tenant->domains()->create(['domain' => $tenantId.'.localhost']);

        $this->info("Tenant [{$tenantId}] created in central DB.");

        $this->line('Creating tenant database...');
        try {
            $tenant->database()->manager()->createDatabase($tenant);
            $this->line('Database created.');
        } catch (\Throwable $e) {
            $this->warn("Database may already exist: {$e->getMessage()}");
        }

        $this->line('Running tenant migrations...');
        $exitCode = $this->call('tenants:migrate', [
            '--tenants' => [$tenantId],
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            $this->error("Tenant migrations failed for [{$tenantId}].");

            return self::FAILURE;
        }

        $this->info("Tenant migrations applied for [{$tenantId}].");

        if ($this->option('provision')) {
            $this->line('Provisioning default data...');
            tenancy()->initialize($tenant);
            try {
                $company = Company::create([
                    'name' => 'Smoke Company',
                    'date_type' => 'AD',
                ]);

                Branch::create([
                    'name' => 'Head Office',
                    'is_main' => true,
                    'is_active' => true,
                ]);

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

                $this->info('Default data provisioned.');
            } finally {
                tenancy()->end();
            }
        }

        $this->outputTenantId($tenantId);

        return self::SUCCESS;
    }

    protected function outputTenantId(string $tenantId): void
    {
        $this->newLine();
        $this->line('â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€');
        $this->info("  SMOKE TENANT ID: {$tenantId}");
        $this->line('â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€');
        $this->line("  Domain:  {$tenantId}.".env('CENTRAL_DOMAIN', '127.0.0.1:8000'));
        $this->line("  Run:     php artisan vouchers:identity-map-dry-run --tenant={$tenantId}");
        $this->line("  Run:     php artisan tenant:schema-readiness-scan --tenant={$tenantId}");
        $this->line("  Cleanup: php artisan dev:destroy-smoke-tenant {$tenantId}");
        $this->line('â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€');
    }
}
