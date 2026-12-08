<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves the financial-statement nature (asset | liability | equity | income
 * | expense) of each per-company account so P&L and balance-sheet providers can
 * section their lines.
 *
 * Preferred source — the tenant chart of accounts:
 *   company_accounts.account_id -> tenant `accounts.account_group_id`
 *   -> tenant `account_groups.group_nature`
 * fetched in a single tenant query.
 *
 * Fallback — when the tenant chart is unreachable (tenancy not initialized,
 * the `accounts` table is absent, or the account_id has no tenant match, e.g.
 * operational accounts auto-created with a synthetic account_id) the nature is
 * derived from the `company_accounts.code` prefix via {@see classifyByCode()}.
 */
class AccountNatureResolver
{
    /**
     * @param  Collection<int, object>  $companyAccounts  rows exposing id, code, alias, account_id
     * @return array<int, string> company_account_id => asset|liability|equity|income|expense
     */
    public function resolve(Collection $companyAccounts): array
    {
        $natures = $this->tenantNatures(
            $companyAccounts->pluck('account_id')->filter()->unique()->all()
        );

        $map = [];
        foreach ($companyAccounts as $account) {
            $accountId = (int) $account->account_id;
            $map[(int) $account->id] = $natures[$accountId]
                ?? self::classifyByCode((string) ($account->code ?? ''));
        }

        return $map;
    }

    /**
     * account_id => group_nature from the tenant chart, in one query.
     *
     * @param  array<int, mixed>  $accountIds
     * @return array<int, string>
     */
    private function tenantNatures(array $accountIds): array
    {
        if ($accountIds === [] || ! function_exists('tenancy') || ! tenancy()->initialized) {
            return [];
        }

        try {
            if (! Schema::connection('tenant')->hasTable('accounts')) {
                return [];
            }

            $rows = DB::connection('tenant')
                ->table('accounts as a')
                ->leftJoin('account_groups as g', 'g.id', '=', 'a.account_group_id')
                ->whereIn('a.id', $accountIds)
                ->get(['a.id as account_id', 'g.group_nature as nature']);

            $map = [];
            foreach ($rows as $row) {
                if ($row->nature !== null && $row->nature !== '') {
                    $map[(int) $row->account_id] = (string) $row->nature;
                }
            }

            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Code-prefix fallback heuristic (used only when the tenant chart cannot be
     * reached). Matches are case-insensitive substrings of the account code.
     *
     * Order matters: income/expense/equity are checked before liability so that
     * e.g. `CAPITAL` wins over the `AP` liability token. Anything unrecognised
     * defaults to `asset`.
     */
    public static function classifyByCode(string $code): string
    {
        $code = strtoupper($code);

        $patterns = [
            'income' => ['REV', 'SALES', 'INCOME', 'TURNOVER', 'DISCOUNT_RECEIVED'],
            'expense' => ['EXP', 'COST', 'PURCHASE', 'COGS', 'SALARY', 'WAGE', 'RENT', 'DEPRECIATION'],
            'equity' => ['EQ', 'CAPITAL', 'RETAIN', 'RESERVE', 'DRAWING'],
            'liability' => ['LIAB', 'AP', 'PAYABLE', 'VAT', 'TDS', 'DUTY', 'LOAN', 'OVERDRAFT'],
            'asset' => ['ASSET', 'CASH', 'BANK', 'AR', 'RECEIVABLE', 'INVENTORY', 'STOCK', 'FIXED', 'PREPAID'],
        ];

        foreach ($patterns as $nature => $needles) {
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($code, $needle)) {
                    return $nature;
                }
            }
        }

        return 'asset';
    }
}
