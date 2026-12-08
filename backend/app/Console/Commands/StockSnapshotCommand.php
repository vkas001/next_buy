<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Inventory\Services\StockPeriodBalanceService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Console\Command;
use Throwable;

/**
 * Production entry point for {@see StockPeriodBalanceService}: snapshot each
 * company's stock period balances for a fiscal year, and optionally carry the
 * closing balances forward as the next fiscal year's opening.
 *
 * Previously the service was only reachable from tests (dead in runtime).
 */
class StockSnapshotCommand extends Command
{
    protected $signature = 'stock:snapshot
                            {--tenant=* : Tenant ids (default: all)}
                            {--company=* : Company ids (default: all in the tenant)}
                            {--branch= : Restrict to a single branch id}
                            {--carry-forward : Also seed the next fiscal year opening}';

    protected $description = 'Snapshot stock period balances per company (optionally carry forward to the next fiscal year).';

    public function handle(): int
    {
        $tenantIds = array_values(array_filter((array) $this->option('tenant')));
        $companyIds = array_map('intval', array_filter((array) $this->option('company')));
        $branchId = $this->option('branch') !== null ? (int) $this->option('branch') : null;
        $carryForward = (bool) $this->option('carry-forward');

        $tenants = $tenantIds !== []
            ? Tenant::query()->whereIn('id', $tenantIds)->get()
            : Tenant::query()->get();

        $runs = 0;
        $rows = 0;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $companies = Company::query()
                    ->when($companyIds !== [], fn ($q) => $q->whereIn('id', $companyIds))
                    ->get();

                foreach ($companies as $company) {
                    app(CompanyDatabaseManager::class)->setCompanyConnection((int) $company->id, (string) $tenant->id);

                    $fiscalYear = FiscalYear::query()
                        ->orderByDesc('is_current')
                        ->orderByDesc('start_date')
                        ->first();

                    if ($fiscalYear === null) {
                        $this->warn("  [{$tenant->id}/{$company->id}] no fiscal year — skipped.");

                        continue;
                    }

                    $service = app(StockPeriodBalanceService::class);
                    $count = $service->snapshot($fiscalYear, $branchId);
                    $rows += $count;
                    $runs++;

                    if ($carryForward) {
                        $next = FiscalYear::query()
                            ->where('start_date', '>', $fiscalYear->end_date)
                            ->orderBy('start_date')
                            ->first();

                        if ($next !== null) {
                            $service->carryForward($fiscalYear, $next);
                        }
                    }

                    $this->line("  [{$tenant->id}/{$company->id}] snapshot {$count} row(s) for FY {$fiscalYear->id}.");
                }
            } catch (Throwable $e) {
                $this->error("  [{$tenant->id}] failed: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        $this->info("stock:snapshot complete — {$runs} company run(s), {$rows} balance row(s).");

        return self::SUCCESS;
    }
}
