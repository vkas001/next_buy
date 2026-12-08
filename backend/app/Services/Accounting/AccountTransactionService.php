<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Company;
use App\Services\Reports\GroupConsolidationService;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Per-company transaction activity for a tenant-shared ledger account.
 *
 * The chart of accounts is tenant-wide, but postings live in each company
 * database behind the `company_accounts` bridge. This service fans out over
 * every active company of the current tenant, switching the `company`
 * connection per company and restoring it afterwards (the same pattern as
 * {@see GroupConsolidationService}). A failing company
 * degrades into a visible warning instead of failing the whole response.
 *
 * Amounts are returned in MAJOR units (per the company's money precision) so
 * the frontend can render them directly, matching AccountResource balances.
 */
class AccountTransactionService
{
    public function __construct(protected CompanyDatabaseManager $companyDatabaseManager) {}

    /**
     * @return array{
     *     account_id: int,
     *     companies: array<int, array<string, mixed>>,
     *     warnings: array<int, array<string, mixed>>
     * }
     */
    public function forAccount(Account $account): array
    {
        $companies = Company::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name']);

        $previousConnection = config('database.connections.company');
        $previousCompanyId = config('tenant.company_id');
        $collected = [];
        $warnings = [];

        try {
            foreach ($companies as $company) {
                try {
                    $this->companyDatabaseManager->setCompanyConnection((int) $company->id);
                    // Activate the per-company context so CompanyScoped models
                    // (money precision, currency setting) resolve against the
                    // company connection rather than the tenant DB.
                    config(['tenant.company_id' => (int) $company->id]);
                    app(CompanyMoneyPrecision::class)->forget();

                    $result = $this->collectCompany($account, $company);

                    // Only surface companies the account is actually bridged to.
                    if (($result['has_bridge'] ?? false) === true) {
                        $collected[] = $result;
                    }
                } catch (Throwable $exception) {
                    Log::warning('Account transaction collection failed', [
                        'account_id' => $account->id,
                        'company_id' => $company->id,
                        'error' => $exception->getMessage(),
                    ]);

                    $warnings[] = [
                        'company_id' => (int) $company->id,
                        'company_name' => (string) $company->name,
                        'reason' => 'database_unavailable',
                    ];
                }
            }
        } finally {
            app(CompanyMoneyPrecision::class)->forget();
            config(['tenant.company_id' => $previousCompanyId]);

            if ($previousConnection === null) {
                config()->offsetUnset('database.connections.company');
            } else {
                config(['database.connections.company' => $previousConnection]);
            }

            try {
                DB::purge('company');
            } catch (Throwable) {
                // The company connection may not have been registered.
            }
        }

        return [
            'account_id' => (int) $account->id,
            'companies' => $collected,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectCompany(Account $account, Company $company): array
    {
        $connection = DB::connection('company');

        $bridge = $connection->table('company_accounts')
            ->where('account_id', $account->id)
            ->first(['id', 'code', 'alias', 'is_active']);

        $precision = app(CompanyMoneyPrecision::class)->current();
        $currency = CompanyCurrencySetting::query()->first()?->baseCurrency?->code;

        if ($bridge === null) {
            return [
                'company_id' => (int) $company->id,
                'company_name' => (string) $company->name,
                'company_account_id' => null,
                'has_bridge' => false,
                'currency' => $currency,
                'opening' => ['debit' => 0.0, 'credit' => 0.0],
                'totals' => ['debit' => 0.0, 'credit' => 0.0],
                'balances' => [],
                'rows' => [],
            ];
        }

        $companyAccountId = (int) $bridge->id;
        $openingNet = $this->openingNet($companyAccountId, $this->currentFiscalYearId($connection));

        $lines = $connection->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->where('vd.company_account_id', $companyAccountId)
            ->orderBy('v.date')
            ->orderBy('v.id')
            ->orderBy('vd.id')
            ->get([
                'v.id as voucher_id',
                'v.number as number',
                'v.date as date',
                'v.reference as reference',
                'v.narration as voucher_narration',
                'vd.narration as line_narration',
                'vd.type as type',
                'vd.amount as amount',
            ]);

        $balance = $openingNet;
        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($lines as $line) {
            $amount = (int) ($line->amount ?? 0);
            $isDebit = $line->type === 'D';
            $debit = $isDebit ? $amount : 0;
            $credit = $isDebit ? 0 : $amount;
            $balance += $debit - $credit;
            $totalDebit += $debit;
            $totalCredit += $credit;

            $rows[] = [
                'voucher_id' => (int) $line->voucher_id,
                'number' => (string) $line->number,
                'date' => (string) $line->date,
                'narration' => $line->line_narration ?? $line->voucher_narration,
                'reference' => $line->reference,
                'debit' => (float) $precision->toDecimal($debit),
                'credit' => (float) $precision->toDecimal($credit),
                'balance' => (float) $precision->toDecimal($balance),
            ];
        }

        return [
            'company_id' => (int) $company->id,
            'company_name' => (string) $company->name,
            'company_account_id' => $companyAccountId,
            'has_bridge' => true,
            'currency' => $currency,
            'opening' => [
                'debit' => (float) $precision->toDecimal($openingNet >= 0 ? $openingNet : 0),
                'credit' => (float) $precision->toDecimal($openingNet < 0 ? -$openingNet : 0),
            ],
            'totals' => [
                'debit' => (float) $precision->toDecimal($totalDebit),
                'credit' => (float) $precision->toDecimal($totalCredit),
            ],
            'balances' => $this->balances($connection, $companyAccountId, $precision),
            'rows' => $rows,
        ];
    }

    /**
     * Company-scoped opening balances for the account bridge, one entry per
     * fiscal year, converted to major units.
     *
     * @return array<int, array<string, mixed>>
     */
    private function balances(ConnectionInterface $connection, int $companyAccountId, MoneyPrecision $precision): array
    {
        $balances = [];

        $rows = $connection->table('account_balances as ab')
            ->leftJoin('fiscal_years as fy', 'fy.id', '=', 'ab.fiscal_year_id')
            ->where('ab.company_account_id', $companyAccountId)
            ->orderBy('fy.start_date')
            ->orderBy('ab.fiscal_year_id')
            ->get([
                'ab.fiscal_year_id',
                'ab.branch_id',
                'fy.name as fiscal_year_name',
                'ab.opening_balance',
                'ab.opening_balance_type',
                'ab.previous_year_balance',
                'ab.previous_year_balance_type',
                'ab.is_closed',
            ]);

        foreach ($rows as $row) {
            $balances[] = [
                'fiscal_year_id' => $row->fiscal_year_id !== null ? (int) $row->fiscal_year_id : null,
                'fiscal_year_name' => $row->fiscal_year_name,
                'branch_id' => $row->branch_id !== null ? (int) $row->branch_id : null,
                'opening_balance' => (float) $precision->toDecimal((int) ($row->opening_balance ?? 0)),
                'opening_balance_type' => $row->opening_balance_type,
                'previous_year_balance' => (float) $precision->toDecimal((int) ($row->previous_year_balance ?? 0)),
                'previous_year_balance_type' => $row->previous_year_balance_type,
                'is_closed' => (bool) $row->is_closed,
            ];
        }

        return $balances;
    }

    private function currentFiscalYearId(ConnectionInterface $connection): ?int
    {
        $today = now()->toDateString();

        $id = $connection->table('fiscal_years')
            ->where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->orderByDesc('start_date')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Net explicit opening (debit-positive) for the company account. Movement
     * before a window is not subtracted here because the endpoint lists every
     * line, so the running balance starts from this explicit opening.
     */
    private function openingNet(int $companyAccountId, ?int $fiscalYearId): int
    {
        $row = DB::connection('company')
            ->table('account_balances')
            ->where('company_account_id', $companyAccountId)
            ->when($fiscalYearId, fn ($query) => $query->where('fiscal_year_id', $fiscalYearId))
            ->selectRaw("COALESCE(SUM(CASE WHEN opening_balance_type = 'D' THEN opening_balance ELSE 0 END), 0) as debit")
            ->selectRaw("COALESCE(SUM(CASE WHEN opening_balance_type = 'C' THEN opening_balance ELSE 0 END), 0) as credit")
            ->first();

        return (int) ($row->debit ?? 0) - (int) ($row->credit ?? 0);
    }
}
