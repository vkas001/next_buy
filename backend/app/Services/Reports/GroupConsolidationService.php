<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Company;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use App\Services\Tenancy\CompanyDatabaseManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Group Consolidation Service â€” additive consolidation of ledger figures
 * across ALL active companies of the current tenant (owner console v1).
 *
 * The chart of accounts is tenant-wide: every company's posting lines
 * reference the same tenant-DB account ids through the per-company
 * `company_accounts` bridge, so consolidation is a plain sum by account id.
 * Per company the service switches the `company` connection, runs aggregate
 * queries, and restores the previous connection config in `finally`. A
 * failing company degrades into a visible warning instead of failing the
 * whole report. No intercompany eliminations in v1 (see
 * ibiz_docs_v2/v2-group-reports-design.md).
 *
 * All monetary figures are signed integer minor units, normalized
 * debit-positive internally (+D / âˆ’C) and sign-adjusted per presentation.
 */
class GroupConsolidationService
{
    private const CACHE_TTL_SECONDS = 60;

    private const DEBIT = 'D';

    /** Seeded COA groups backing the Receivables KPI. */
    private const RECEIVABLE_GROUPS = ['Accounts Receivable / Sundry Debtors', 'Customer Ledger'];

    /** Seeded COA groups backing the Payables KPI. */
    private const PAYABLE_GROUPS = ['Accounts Payable / Sundry Creditors', 'Supplier Ledger'];

    /** Seeded COA groups backing the Cash & Bank KPI. */
    private const CASH_BANK_GROUPS = ['Cash-in-Hand', 'Bank Accounts'];

    /**
     * Warnings collected during the last build, shaped [companyId => reason].
     *
     * @var array<int, string>
     */
    private array $warnings = [];

    /**
     * Tenant-wide chart metadata memoized per build: [accountsById, groupsById].
     *
     * @var array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}|null
     */
    private ?array $chartCache = null;

    public function __construct(protected CompanyDatabaseManager $companyDatabaseManager) {}

    /**
     * Active companies the owner consolidates over.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function activeCompanies(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        return Company::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (Company $company) => [
                'id' => (int) $company->id,
                'name' => (string) $company->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Consolidated trial balance as of an AD date.
     *
     * @return array<string, mixed>
     */
    public function trialBalance(string $asOf): array
    {
        return $this->cached('trial-balance', ['as_of' => $asOf], function () {
            $collected = $this->collected;

            return [
                'rows' => $this->mergedRows(
                    $collected,
                    fn (string $nature) => in_array($nature, ['asset', 'liability', 'equity', 'income', 'expense'], true),
                    'as_of'
                ),
                'totals' => $this->trialBalanceTotals($collected),
            ];
        }, CarbonImmutable::parse($asOf));
    }

    /**
     * Consolidated profit & loss over an AD date range.
     *
     * @return array<string, mixed>
     */
    public function profitLoss(string $from, string $to): array
    {
        return $this->cached('profit-loss', ['from' => $from, 'to' => $to], function () {
            $collected = $this->collected;

            return [
                'rows' => $this->mergedRows(
                    $collected,
                    fn (string $nature) => in_array($nature, ['income', 'expense'], true),
                    'period'
                ),
            ];
        }, CarbonImmutable::parse($to), CarbonImmutable::parse($from));
    }

    /**
     * Consolidated balance sheet as of an AD date. Adds a computed
     * "Current Year Earnings" equity row so the sheet balances whenever the
     * underlying ledgers balance (DR = CR upstream).
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(string $asOf): array
    {
        return $this->cached('balance-sheet', ['as_of' => $asOf], function () {
            $collected = $this->collected;

            return [
                'rows' => $this->balanceSheetRows($collected),
            ];
        }, CarbonImmutable::parse($asOf));
    }

    /**
     * Consolidated KPI strip: revenue over the period plus as-of receivables,
     * payables, and cash+bank (anchored at `to`).
     *
     * @return array<string, mixed>
     */
    public function kpis(string $from, string $to): array
    {
        return $this->cached('kpis', ['from' => $from, 'to' => $to], function () {
            $collected = $this->collected;
            [$accountsById, $groupsById] = $this->chart();
            $kpiRoots = $this->kpiRootGroupIds($groupsById);

            $definitions = [
                'revenue' => ['sign' => 'credit', 'column' => 'period', 'natures' => ['income'], 'ids' => null],
                'receivables' => ['sign' => 'debit', 'column' => 'as_of', 'ids' => $kpiRoots['receivables'], 'natures' => null],
                'payables' => ['sign' => 'credit', 'column' => 'as_of', 'ids' => $kpiRoots['payables'], 'natures' => null],
                'cash_bank' => ['sign' => 'debit', 'column' => 'as_of', 'ids' => $kpiRoots['cash_bank'], 'natures' => null],
            ];

            $kpis = [];
            foreach ($definitions as $key => $definition) {
                $kpis[$key] = $this->summedAcrossCompanies(
                    $collected,
                    $definition['column'],
                    $definition['sign'],
                    $definition['ids'],
                    $definition['natures'],
                    $accountsById,
                    $groupsById
                );
            }

            return ['kpis' => $kpis];
        }, CarbonImmutable::parse($to), CarbonImmutable::parse($from));
    }

    // -------------------------------------------------------------------------
    // Collection (fan-out)
    // -------------------------------------------------------------------------

    /**
     * Figures collected for the report currently being built, keyed by
     * company id: {company_id, name, as_of[], period[]} with signed minor
     * units (debit-positive) keyed by tenant account id.
     *
     * @var array<string, mixed>
     */
    private array $collected = [];

    /**
     * Fan out over all active companies, switching the `company` connection
     * per company and restoring it afterwards. Populates $this->collected
     * plus $this->warnings for skipped companies.
     */
    private function collect(CarbonImmutable $anchor, ?CarbonImmutable $periodFrom): void
    {
        $this->warnings = [];
        $this->chartCache = null;
        $this->collected = [];

        $previousConnection = config('database.connections.company');

        try {
            foreach ($this->activeCompanies() as $company) {
                try {
                    $this->companyDatabaseManager->setCompanyConnection($company['id']);

                    $this->collected[(string) $company['id']] = $this->collectCompany(
                        $company,
                        $anchor,
                        $periodFrom
                    );
                } catch (Throwable $exception) {
                    Log::warning('Group report company collection failed', [
                        'company_id' => $company['id'],
                        'error' => $exception->getMessage(),
                    ]);
                    $this->warnings[$company['id']] = 'database_unavailable';
                }
            }
        } finally {
            if ($previousConnection === null) {
                config()->offsetUnset('database.connections.company');
            } else {
                config(['database.connections.company' => $previousConnection]);
            }

            try {
                DB::purge('company');
            } catch (Throwable) {
                // The company connection may not exist yet.
            }
        }
    }

    /**
     * Collect one company's figures on the already-active company connection.
     * As-of balances = FY openings + FY-to-anchor activity (ledger Â§4
     * semantics, no opening/all-lines double-count).
     *
     * @param  array{id: int, name: string}  $company
     * @return array{company_id: int, name: string, as_of: array<int, int>, period: array<int, int>}
     */
    private function collectCompany(array $company, CarbonImmutable $anchor, ?CarbonImmutable $periodFrom): array
    {
        $connection = DB::connection('company');

        $fiscalYear = $connection->table('fiscal_years')
            ->where('start_date', '<=', $anchor->toDateString())
            ->where('end_date', '>=', $anchor->toDateString())
            ->orderByDesc('start_date')
            ->first(['id', 'start_date']);

        if ($fiscalYear === null) {
            $this->warnings[$company['id']] = 'no_fiscal_year';

            return [
                'company_id' => $company['id'],
                'name' => $company['name'],
                'as_of' => [],
                'period' => [],
            ];
        }

        $fyStart = CarbonImmutable::parse($fiscalYear->start_date)->toDateString();
        $anchorDate = $anchor->toDateString();
        $signedLine = "CASE WHEN vd.type = '".self::DEBIT."' THEN vd.amount ELSE -vd.amount END";

        // One aggregate pass per company: FY-to-anchor activity plus, when a
        // period window is requested, the narrower from-to window.
        $activityQuery = $connection->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->join('company_accounts as ca', 'ca.id', '=', 'vd.company_account_id')
            ->whereBetween('v.date', [$fyStart, $anchorDate])
            ->groupBy('ca.account_id');

        if ($periodFrom !== null) {
            $activityQuery->selectRaw(
                "ca.account_id, SUM({$signedLine}) as fy_signed, "
                ."SUM(CASE WHEN v.date >= ? THEN {$signedLine} ELSE 0 END) as period_signed",
                [$periodFrom->toDateString()]
            );
        } else {
            $activityQuery->selectRaw("ca.account_id, SUM({$signedLine}) as fy_signed");
        }

        $fyActivity = [];
        $periodActivity = [];
        foreach ($activityQuery->get() as $row) {
            $accountId = (int) $row->account_id;
            $fyActivity[$accountId] = (int) $row->fy_signed;

            if ($periodFrom !== null && property_exists($row, 'period_signed')) {
                $periodActivity[$accountId] = (int) $row->period_signed;
            }
        }

        // Fiscal-year openings, summed debit-positive per tenant account.
        $openings = [];
        foreach (
            $connection->table('account_balances as ab')
                ->join('company_accounts as ca', 'ca.id', '=', 'ab.company_account_id')
                ->where('ab.fiscal_year_id', $fiscalYear->id)
                ->groupBy('ca.account_id')
                ->selectRaw(
                    "ca.account_id, SUM(CASE WHEN ab.opening_balance_type = '".self::DEBIT
                    ."' THEN ab.opening_balance ELSE -ab.opening_balance END) as signed_opening"
                )
                ->get() as $row
        ) {
            $openings[(int) $row->account_id] = (int) $row->signed_opening;
        }

        $asOf = [];
        foreach ($openings + $fyActivity as $accountId => $_) {
            $asOf[$accountId] = ($openings[$accountId] ?? 0) + ($fyActivity[$accountId] ?? 0);
        }

        return [
            'company_id' => $company['id'],
            'name' => $company['name'],
            'as_of' => $asOf,
            'period' => $periodActivity,
        ];
    }

    // -------------------------------------------------------------------------
    // Merging / presentation
    // -------------------------------------------------------------------------

    /**
     * Merge collected company figures into account rows filtered by group
     * nature, presented credit-positive for liability/equity/income and
     * debit-positive for asset/expense.
     *
     * @param  array<string, mixed>  $collected
     * @return array<int, array<string, mixed>>
     */
    private function mergedRows(array $collected, callable $natureFilter, string $column): array
    {
        [, $groupsById] = $this->chart();

        $values = [];
        foreach ($collected as $companyData) {
            foreach ($companyData[$column] as $accountId => $signedAmount) {
                $values[$accountId][$companyData['company_id']] =
                    ($values[$accountId][$companyData['company_id']] ?? 0) + $signedAmount;
            }
        }

        $rows = [];
        foreach ($values as $accountId => $perCompany) {
            $meta = $this->accountMeta((int) $accountId);
            if ($meta === null) {
                continue;
            }

            $nature = $meta['group_nature'];
            if (! $natureFilter($nature)) {
                continue;
            }

            $sign = in_array($nature, ['asset', 'expense'], true) ? 1 : -1;
            $total = 0;
            $presented = [];
            foreach ($perCompany as $companyId => $amount) {
                $presentedValue = $sign * $amount;
                $presented[$companyId] = $presentedValue;
                $total += $presentedValue;
            }

            if ($total === 0) {
                continue;
            }

            ksort($presented);
            $rows[] = [
                'sort_group_order' => $meta['display_order'],
                'row' => [
                    'account_id' => (int) $accountId,
                    'code' => $meta['code'],
                    'name' => $meta['name'],
                    'group_name' => $meta['group_name'],
                    'group_nature' => $nature,
                    'normal_balance_type' => $meta['normal_balance_type'],
                    'per_company' => $presented,
                    'total' => $total,
                ],
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [
            $a['sort_group_order'],
            $a['row']['code'] ?? '',
            $a['row']['name'],
        ] <=> [
            $b['sort_group_order'],
            $b['row']['code'] ?? '',
            $b['row']['name'],
        ]);

        return array_column($rows, 'row');
    }

    /**
     * Balance sheet rows: as-of asset/liability/equity rows plus the computed
     * current-year earnings equity row (credit-positive), appended last.
     *
     * @param  array<string, mixed>  $collected
     * @return array<int, array<string, mixed>>
     */
    private function balanceSheetRows(array $collected): array
    {
        $rows = $this->mergedRows(
            $collected,
            fn (string $nature) => in_array($nature, ['asset', 'liability', 'equity'], true),
            'as_of'
        );

        $earningsPerCompany = [];
        foreach ($collected as $companyData) {
            // Current-year earnings, credit-positive = âˆ’(Î£ incomeD + Î£ expenseD).
            $earnings = 0;
            foreach ($companyData['as_of'] as $accountId => $signed) {
                if (in_array($this->accountNature((int) $accountId), ['income', 'expense'], true)) {
                    $earnings -= $signed;
                }
            }

            $earningsPerCompany[$companyData['company_id']] = $earnings;
        }

        $totalEarnings = array_sum($earningsPerCompany);

        if ($totalEarnings !== 0) {
            ksort($earningsPerCompany);
            $rows[] = [
                'account_id' => null,
                'code' => null,
                'name' => 'Current Year Earnings',
                'group_name' => 'Equity / Capital',
                'group_nature' => 'equity',
                'normal_balance_type' => 'C',
                'computed' => true,
                'per_company' => $earningsPerCompany,
                'total' => $totalEarnings,
            ];
        }

        return $rows;
    }

    /**
     * Trial-balance totals in debit-normalized terms: debits are the summed
     * positive balances, credits the absolute sum of the negative ones.
     *
     * @param  array<string, mixed>  $collected
     * @return array{debits: int, credits: int, difference: int}
     */
    private function trialBalanceTotals(array $collected): array
    {
        $debits = 0;
        $credits = 0;

        foreach ($collected as $companyData) {
            foreach ($companyData['as_of'] as $signed) {
                if ($signed > 0) {
                    $debits += $signed;
                } else {
                    $credits += -$signed;
                }
            }
        }

        return [
            'debits' => $debits,
            'credits' => $credits,
            'difference' => $debits - $credits,
        ];
    }

    /**
     * Sum one column across companies restricted to explicit group ids or
     * group natures, returned as {total, per_company} in presentation sign.
     *
     * @param  array<string, mixed>  $collected
     * @param  array<int, int>|null  $groupIds
     * @param  array<int, string>|null  $natures
     * @return array{total: int, per_company: array<string, int>}
     */
    private function summedAcrossCompanies(
        array $collected,
        string $column,
        string $sign,
        ?array $groupIds,
        ?array $natures,
        array $accountsById,
        array $groupsById
    ): array {
        $expanded = $groupIds !== null ? $this->expandToGroupIds($groupIds, $groupsById) : null;

        $perCompany = [];
        $total = 0;

        foreach ($collected as $companyData) {
            $sum = 0;
            foreach ($companyData[$column] as $accountId => $signed) {
                $groupId = $accountsById[$accountId]['account_group_id'] ?? null;
                $nature = $groupId !== null ? ($groupsById[$groupId]['group_nature'] ?? null) : null;

                if ($expanded !== null) {
                    if ($groupId === null || ! in_array($groupId, $expanded, true)) {
                        continue;
                    }
                } elseif ($natures !== null && ! in_array((string) $nature, $natures, true)) {
                    continue;
                }

                $sum += $sign === 'credit' ? -$signed : $signed;
            }

            $perCompany[$companyData['company_id']] = $sum;
            $total += $sum;
        }

        ksort($perCompany);

        return [
            'total' => $total,
            'per_company' => $perCompany,
        ];
    }

    // -------------------------------------------------------------------------
    // Metadata & helpers
    // -------------------------------------------------------------------------

    /**
     * Tenant-wide chart metadata loaded once per build from the tenant DB.
     *
     * @return array{0: array<int, array{id: int, code: string|null, name: string, account_group_id: int|null}>, 1: array<int, array{id: int, name: string, group_nature: string, normal_balance_type: string|null, display_order: int, path: string|null}>}
     */
    private function chart(): array
    {
        if ($this->chartCache === null) {
            $accounts = Account::query()
                ->get(['id', 'code', 'name', 'account_group_id'])
                ->map(fn (Account $account) => [
                    'id' => (int) $account->id,
                    'code' => $account->code,
                    'name' => $account->name,
                    'account_group_id' => $account->account_group_id !== null
                        ? (int) $account->account_group_id
                        : null,
                ])
                ->keyBy(fn (array $account) => $account['id'])
                ->all();

            $groups = AccountGroup::query()
                ->get(['id', 'name', 'group_nature', 'normal_balance_type', 'display_order', 'path'])
                ->map(fn (AccountGroup $group) => [
                    'id' => (int) $group->id,
                    'name' => (string) $group->name,
                    'group_nature' => (string) $group->group_nature,
                    'normal_balance_type' => $group->normal_balance_type,
                    'display_order' => (int) $group->display_order,
                    'path' => $group->path,
                ])
                ->keyBy(fn (array $group) => $group['id'])
                ->all();

            $this->chartCache = [$accounts, $groups];
        }

        return $this->chartCache;
    }

    /**
     * Merged metadata for one account: [code, name, group_name, group_nature,
     * normal_balance_type, display_order], or null when unknown.
     *
     * @return array<string, mixed>|null
     */
    private function accountMeta(int $accountId): ?array
    {
        [$accountsById, $groupsById] = $this->chart();

        $account = $accountsById[$accountId] ?? null;
        if ($account === null) {
            return null;
        }

        $group = $account['account_group_id'] !== null
            ? ($groupsById[$account['account_group_id']] ?? null)
            : null;

        return [
            'code' => $account['code'],
            'name' => $account['name'],
            'group_name' => $group['name'] ?? null,
            'group_nature' => $group['group_nature'] ?? 'asset',
            'normal_balance_type' => $group['normal_balance_type'] ?? null,
            'display_order' => $group['display_order'] ?? PHP_INT_MAX,
        ];
    }

    private function accountNature(int $accountId): string
    {
        return $this->accountMeta($accountId)['group_nature'] ?? 'asset';
    }

    /**
     * Resolve seeded KPI root groups to their subtree ids (path-based).
     *
     * @param  array<int, array<string, mixed>>  $groupsById
     * @return array<string, array<int, int>>
     */
    private function kpiRootGroupIds(array $groupsById): array
    {
        $resolve = static function (array $names) use ($groupsById): array {
            $roots = [];
            foreach ($names as $name) {
                foreach ($groupsById as $id => $group) {
                    if ($group['name'] === $name) {
                        $roots[] = (int) $id;
                    }
                }
            }

            return $roots;
        };

        return [
            'receivables' => $resolve(self::RECEIVABLE_GROUPS),
            'payables' => $resolve(self::PAYABLE_GROUPS),
            'cash_bank' => $resolve(self::CASH_BANK_GROUPS),
        ];
    }

    /**
     * Expand root group ids to include their whole path-subtree.
     *
     * @param  array<int, int>  $rootIds
     * @param  array<int, array<string, mixed>>  $groupsById
     * @return array<int, int>
     */
    private function expandToGroupIds(array $rootIds, array $groupsById): array
    {
        $paths = [];
        foreach ($rootIds as $groupId) {
            if (isset($groupsById[$groupId]) && $groupsById[$groupId]['path'] !== null) {
                $paths[] = (string) $groupsById[$groupId]['path'];
            }
        }

        if ($paths === []) {
            return [];
        }

        $ids = [];
        foreach ($groupsById as $id => $group) {
            foreach ($paths as $path) {
                if ($group['path'] !== null && str_starts_with((string) $group['path'], $path)) {
                    $ids[] = (int) $id;
                    break;
                }
            }
        }

        return $ids;
    }

    /**
     * Cache wrapper: fans out, builds the report payload under the reporting
     * cache convention (short TTL; key carries params + company set), and
     * wraps it with the shared envelope fragments.
     *
     * @return array<string, mixed>
     */
    private function cached(string $report, array $params, \Closure $builder, CarbonImmutable $anchor, ?CarbonImmutable $periodFrom = null): array
    {
        $companies = $this->activeCompanies();

        ksort($params);

        $key = sprintf(
            'group:%s:%s:%s:%s',
            tenancy()->tenant?->id ?? 'none',
            $report,
            sha1((string) json_encode($params)),
            sha1((string) json_encode(array_column($companies, 'id')))
        );

        $data = Cache::remember($key, now()->addSeconds(self::CACHE_TTL_SECONDS), function () use ($builder, $anchor, $periodFrom) {
            $this->collect($anchor, $periodFrom);
            $built = $builder();

            $warnings = [];
            foreach ($this->warnings as $companyId => $reason) {
                $warnings[] = ['company_id' => $companyId, 'reason' => $reason];
            }

            return $built + ['warnings' => $warnings];
        });

        return [
            'report' => $report,
            'params' => $params,
            'companies' => $companies,
        ] + $data;
    }
}

