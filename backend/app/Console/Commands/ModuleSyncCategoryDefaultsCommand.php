<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioningService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill tenant install rows for existing companies' category-default
 * modules (S0). Companies provisioned before category-default activation are
 * converged idempotently; newly provisioned companies are handled at
 * provisioning time (`CompanyDatabaseManager::provision`).
 */
class ModuleSyncCategoryDefaultsCommand extends Command
{
    protected $signature = 'module:sync-category-defaults
                            {--tenant=* : Tenant IDs to process (default: all active tenants)}
                            {--company=* : Company IDs to process (default: all active companies of the target tenants)}';

    protected $description = 'Seed category-default module install rows for existing companies.';

    public function handle(TenantProvisioningService $provisioning): int
    {
        $tenantIds = (array) $this->option('tenant');
        if ($tenantIds === []) {
            $tenantIds = Tenant::query()->where('is_active', true)->pluck('id')->all();
        }

        $companyFilter = array_values(array_filter(array_map('intval', (array) $this->option('company'))));

        $created = 0;
        $processed = 0;

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);

            if ($tenant === null) {
                $this->warn("Tenant [{$tenantId}] not found — skipped.");

                continue;
            }

            tenancy()->initialize($tenant);

            try {
                $companies = DB::connection('tenant')
                    ->table('companies')
                    ->where('is_active', true)
                    ->when($companyFilter !== [], fn ($query) => $query->whereIn('id', $companyFilter))
                    ->get(['id', 'category']);

                foreach ($companies as $company) {
                    $created += $provisioning->installCategoryDefaultsForCompany(
                        (string) $tenantId,
                        (int) $company->id,
                        $company->category !== null ? (string) $company->category : null,
                    );
                    $processed++;
                }
            } finally {
                tenancy()->end();
            }
        }

        $this->info("Synced category defaults for {$processed} company/companies; {$created} install row(s) created.");

        return self::SUCCESS;
    }
}
