<?php

namespace App\Services\Company;

use App\Models\Company;
use App\Services\Accounting\CompanyAccountingBootstrapService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Support\Facades\DB;
use Throwable;

class CompanyInitialSetupService
{
    public function __construct(
        protected CompanyAccountingBootstrapService $accountingBootstrapService,
    ) {}

    /**
     * Ensure the company can accept transactions: default branch, current
     * fiscal year, then accounting defaults. Branch and fiscal year are
     * persisted FIRST and independently â€” an accounting bootstrap failure is
     * reported but never rolls them back.
     */
    public function ensureTransactionReady(Company $company): array
    {
        return DB::transaction(function () use ($company): array {
            $branch = $this->ensureDefaultBranch($company);
            $fiscalYear = $this->ensureCurrentFiscalYear($company, $branch);

            try {
                $result = $this->accountingBootstrapService->ensureForCompany($company, $branch, $fiscalYear);
            } catch (Throwable $e) {
                report($e);
                $result = ['status' => 'failed', 'error' => $e->getMessage()];
            }

            return [
                'branch' => $branch->fresh(),
                'fiscal_year' => $fiscalYear->fresh(),
                'bootstrap' => $result,
            ];
        });
    }

    public function ensureDefaultBranch(Company $company): Branch
    {
        $existing = Branch::query()
            ->where('is_main', true)
            ->orderBy('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $existing = Branch::query()->orderBy('id')->first();

        if ($existing) {
            return $existing;
        }

        return Branch::create([
            'name' => 'Head Office',
            'is_main' => true,
            'is_active' => true,
        ]);
    }

    public function ensureCurrentFiscalYear(Company $company, ?Branch $branch = null): FiscalYear
    {
        $existing = FiscalYear::query()->where('is_current', true)->first();

        if ($existing) {
            return $existing;
        }

        $existing = FiscalYear::query()->orderBy('id')->first();

        if ($existing) {
            $existing->forceFill(['is_current' => true])->save();

            return $existing->fresh();
        }

        $now = now();
        $year = (int) $now->format('Y');
        $dateType = $company->date_type ?? 'AD';

        $name = "FY {$year}/".($year + 1);
        $code = "{$year}/".($year + 1);

        if ($dateType === 'BS') {
            $bsYear = $year + 57;
            $name = "FY {$bsYear}/".($bsYear + 1);
            $code = "{$bsYear}/".($bsYear + 1);
        }

        return FiscalYear::create([
            'rank' => 1,
            'name' => $name,
            'code' => $code,
            'start_date' => "{$year}-01-01",
            'end_date' => "{$year}-12-31",
            'is_current' => true,
            'allow_entry' => true,
            'is_active' => true,
            'is_closed' => false,
        ]);
    }
}
