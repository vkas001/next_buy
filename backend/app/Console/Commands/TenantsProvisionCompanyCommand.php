<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Accounting\CompanyAccountingBootstrapService;
use App\Services\Company\CompanyDemoUserProvisioner;
use App\Services\Company\CompanyInitialSetupService;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Masters\Services\TaxCategoryDefaultService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Provision a single company in its own process.
 *
 * Provisioning a company database runs the full company migration set
 * (~200 files) plus seeders; the batch seeder provisions one company per
 * industry category (tenant1 alone has 13). Running them in one process is
 * inherently sequential because tenancy/connection state is process-global —
 * so the batch seeder fans the work out to N of these child processes instead,
 * each isolated. The parent (`TenantSeeder`) tracks completion and the progress
 * bar; this command only performs one company and exits.
 *
 * Must receive the tenant id + company name (the row is created by the parent
 * before dispatch so the child can resolve the company on the tenant
 * connection). Idempotent: re-provisioning an already-provisioned company is a
 * no-op inside CompanyDatabaseManager::provision().
 */
class TenantsProvisionCompanyCommand extends Command
{
    protected $signature = 'tenants:provision-company
                            {tenant : Tenant id the company belongs to}
                            {company : Company name (tenant DB row)}
                            {--json : Emit a single JSON result line for the parent}';

    protected $description = 'Provision one company database (single-company worker for parallel seeding).';

    public function __construct(
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        set_time_limit(0);

        $tenantId = (string) $this->argument('tenant');
        $companyName = (string) $this->argument('company');

        $tenant = Tenant::find($tenantId);

        if ($tenant === null) {
            return $this->failJob("Tenant [{$tenantId}] not found.");
        }

        tenancy()->initialize($tenant);

        try {
            $company = Company::withoutGlobalScope('tenant_filter')
                ->where('name', $companyName)
                ->first();

            if ($company === null) {
                return $this->failJob("Company [{$companyName}] not found in tenant [{$tenantId}].");
            }

            $this->companyDatabaseManager->provision(
                (int) $company->id,
                $tenant->id,
                $company->name,
            );

            // Re-establish the company connection so CompanyScoped models
            // resolve to the correct company database (mirrors the batch path).
            $this->companyDatabaseManager->setCompanyConnection((int) $company->id, $tenant->id);
            config(['tenant.company_id' => $company->id]);

            app(TaxCategoryDefaultService::class)->ensureForCompany($company);

            try {
                app(CompanyInitialSetupService::class)->ensureTransactionReady($company);
            } catch (Throwable) {
                app(CompanyAccountingBootstrapService::class)->ensureForCompany($company);
            }

            app(CompanyDemoUserProvisioner::class)->ensure($company, $tenant);

            $payload = [
                'ok' => true,
                'tenant_id' => $tenant->id,
                'company_id' => (int) $company->id,
                'company_name' => $company->name,
                'category' => $company->category,
            ];
        } catch (Throwable $e) {
            return $this->failJob($e->getMessage(), $e);
        } finally {
            config(['tenant.company_id' => null]);
            tenancy()->end();
        }

        if ($this->option('json')) {
            $this->line(json_encode($payload));
        }

        return self::SUCCESS;
    }

    protected function failJob(string $message, ?Throwable $e = null): int
    {
        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => false,
                'error' => $message,
            ]));
        } else {
            $this->error($message);
        }

        if ($e !== null) {
            report($e);
        }

        return self::FAILURE;
    }
}
