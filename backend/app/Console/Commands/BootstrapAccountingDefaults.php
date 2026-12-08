<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Accounting\CompanyAccountingBootstrapService;
use App\Services\Tenancy\CompanyContextResolver;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Console\Command;

class BootstrapAccountingDefaults extends Command
{
    protected $signature = 'accounting:bootstrap-defaults
                            {--tenant= : Only bootstrap a specific tenant ID}
                            {--company= : Only bootstrap a specific company ID}';

    protected $description = 'Bootstrap accounting defaults (ledgers, accounts, tax categories, etc.) for existing companies';

    public function handle(): int
    {
        $service = app(CompanyAccountingBootstrapService::class);

        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        $successCount = 0;
        $failCount = 0;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);
            $this->line("Tenant: {$tenant->id}");

            $companyId = $this->option('company');
            $companies = $companyId
                ? Company::where('id', $companyId)->get()
                : Company::all();

            if ($companies->isEmpty()) {
                $this->warn('  No companies found.');
                tenancy()->end();

                continue;
            }

            foreach ($companies as $company) {
                app(CompanyContextResolver::class)->resolve($company->id);

                // Branch/FiscalYear are CompanyScoped and carry no company_id column
                // (the company database is the isolation boundary), so the
                // Company::branches() / fiscalYears() hasMany relations cannot be
                // used here - they add a where company_id clause that does not exist.
                $branch = rescue(fn () => Branch::query()
                    ->withoutGlobalScope('tenant_filter')
                    ->where('is_active', true)
                    ->orderByDesc('is_main')
                    ->first(), null, false);
                $fiscalYear = rescue(fn () => FiscalYear::query()
                    ->withoutGlobalScope('tenant_filter')
                    ->where('is_active', true)
                    ->orderByDesc('is_current')
                    ->first(), null, false);

                try {
                    $result = $service->ensureForCompany($company, $branch, $fiscalYear);
                    $status = $result['status'] ?? 'unknown';
                    $this->info("  [{$company->id}] {$company->name}: {$status}");
                    $successCount++;
                } catch (\Throwable $e) {
                    $this->error("  [{$company->id}] {$company->name}: FAILED - {$e->getMessage()}");
                    $failCount++;
                } finally {
                    app(CompanyContextResolver::class)->clear();
                }
            }

            tenancy()->end();
        }

        $this->newLine();
        $this->info("Done. {$successCount} succeeded, {$failCount} failed.");

        return $failCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
