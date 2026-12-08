<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cash flow statement (direct method) over posted `vouchers` / `voucher_details`.
 *
 * Every voucher that touches a cash/bank account is decomposed into its
 * non-cash counterpart lines; each counterpart's cash effect is
 * `-(debit - credit)` (a credit to a counterpart is a cash inflow). Counterparts
 * are classified into operating / investing / financing:
 *
 *  - income / expense accounts → operating
 *  - equity accounts           → financing
 *  - other accounts            → code/alias token heuristic (see below), else operating
 *
 * The section totals always reconcile: `operating + investing + financing`
 * equals the period change in cash, so `closing = opening + net_change`.
 *
 * Heuristic (documented, no schema change): the cash/bank account set uses the
 * same code/alias "cash|bank" match as {@see CashBookReport}, and the
 * long-term (investing) vs current split uses token matches on the counterpart
 * account code/alias — a chart that names accounts unconventionally will
 * classify conservatively as operating. All figures are integer minor units.
 */
class CashFlowStatementReport
{
    /** @var array<int, string> */
    private const INVESTING_TOKENS = [
        'FIXED', 'PROPERTY', 'PLANT', 'EQUIPMENT', 'MACHINERY',
        'VEHICLE', 'FURNITURE', 'BUILDING', 'LAND', 'INTANGIBLE', 'INVESTMENT',
    ];

    /** @var array<int, string> */
    private const FINANCING_TOKENS = [
        'LOAN', 'MORTGAGE', 'BOND', 'DEBENTURE', 'CAPITAL',
        'EQUITY', 'RESERVE', 'RETAIN', 'DRAWING', 'SHARE',
    ];

    /**
     * @return array{
     *     from: string|null,
     *     to: string,
     *     currency_code: string,
     *     operating: array<string, mixed>,
     *     investing: array<string, mixed>,
     *     financing: array<string, mixed>,
     *     net_change: int,
     *     opening_cash: int,
     *     closing_cash: int,
     *     note: string|null
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

        $accounts = DB::connection('company')
            ->table('company_accounts')
            ->get(['id', 'code', 'alias', 'account_id']);

        $natures = (new AccountNatureResolver)->resolve($accounts);
        $cashIds = $this->cashOrBankIds($accounts);

        $sections = [
            'operating' => $this->emptySection(),
            'investing' => $this->emptySection(),
            'financing' => $this->emptySection(),
        ];

        if ($cashIds !== []) {
            $voucherIds = $this->voucherIdsTouchingCash($cashIds, $from, $to);

            if ($voucherIds !== []) {
                $lines = DB::connection('company')
                    ->table('voucher_details as vd')
                    ->join('company_accounts as ca', 'ca.id', '=', 'vd.company_account_id')
                    ->whereIn('vd.voucher_id', $voucherIds)
                    ->get([
                        'vd.company_account_id as company_account_id',
                        'vd.type as type',
                        'vd.amount as amount',
                        'ca.code as code',
                        'ca.alias as alias',
                        'ca.account_id as account_id',
                    ]);

                $this->classify($lines, $cashIds, $natures, $sections);
            }
        }

        $netChange = $sections['operating']['net'] + $sections['investing']['net'] + $sections['financing']['net'];
        $openingCash = $this->openingCash($cashIds, $from);

        return [
            'from' => $from,
            'to' => $to,
            'currency_code' => $this->currencyCode(),
            'operating' => $this->finalizeSection($sections['operating']),
            'investing' => $this->finalizeSection($sections['investing']),
            'financing' => $this->finalizeSection($sections['financing']),
            'net_change' => $netChange,
            'opening_cash' => $openingCash,
            'closing_cash' => $openingCash + $netChange,
            'note' => $cashIds === []
                ? 'No cash/bank accounts were recognised in this chart of accounts (matched by "cash"/"bank" in the code or alias).'
                : null,
        ];
    }

    /**
     * Voucher ids in range that have at least one cash/bank line.
     *
     * @param  array<int, int>  $cashIds
     * @return array<int, int>
     */
    private function voucherIdsTouchingCash(array $cashIds, ?string $from, ?string $to): array
    {
        return DB::connection('company')
            ->table('vouchers as v')
            ->join('voucher_details as vd', 'v.id', '=', 'vd.voucher_id')
            ->whereIn('vd.company_account_id', $cashIds)
            ->when($from, fn ($q) => $q->where('v.date', '>=', $from))
            ->where('v.date', '<=', $to)
            ->distinct()
            ->get(['v.id as voucher_id'])
            ->pluck('voucher_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Attribute each non-cash counterpart line's cash effect to a section.
     *
     * @param  Collection<int, object>  $lines
     * @param  array<int, int>  $cashIds
     * @param  array<int, string>  $natures
     * @param  array<string, array{inflow: int, outflow: int, net: int, lines: array<string, array{code: string|null, name: string, amount: int}>}>  $sections
     */
    private function classify(Collection $lines, array $cashIds, array $natures, array &$sections): void
    {
        $cashSet = array_flip($cashIds);

        foreach ($lines as $line) {
            $accountId = (int) $line->company_account_id;
            if (isset($cashSet[$accountId])) {
                continue;
            }

            $signed = $line->type === 'D' ? (int) $line->amount : -(int) $line->amount;
            $cashEffect = -$signed;

            $nature = $natures[$accountId] ?? 'asset';
            $section = $this->section($nature, (string) ($line->code ?? ''), (string) ($line->alias ?? ''));
            $key = ($line->code ?? '').'|'.($line->alias ?? '');

            $sections[$section]['lines'][$key] ??= [
                'code' => $line->code,
                'name' => (string) ($line->alias ?? $line->code ?? ''),
                'amount' => 0,
            ];
            $sections[$section]['lines'][$key]['amount'] += $cashEffect;

            if ($cashEffect >= 0) {
                $sections[$section]['inflow'] += $cashEffect;
            } else {
                $sections[$section]['outflow'] += -$cashEffect;
            }
            $sections[$section]['net'] += $cashEffect;
        }
    }

    private function section(string $nature, string $code, string $name): string
    {
        if ($nature === 'income' || $nature === 'expense') {
            return 'operating';
        }

        if ($nature === 'equity') {
            return 'financing';
        }

        $haystack = strtoupper($code.' '.$name);

        foreach (self::FINANCING_TOKENS as $token) {
            if (str_contains($haystack, $token)) {
                return 'financing';
            }
        }

        foreach (self::INVESTING_TOKENS as $token) {
            if (str_contains($haystack, $token)) {
                return 'investing';
            }
        }

        return 'operating';
    }

    /**
     * Net cash/bank balance as-at `from` (signed: positive = debit).
     *
     * @param  array<int, int>  $cashIds
     */
    private function openingCash(array $cashIds, ?string $from): int
    {
        if ($cashIds === [] || $from === null) {
            return 0;
        }

        $movement = DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->whereIn('vd.company_account_id', $cashIds)
            ->where('v.date', '<', $from)
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "D" THEN vd.amount ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "C" THEN vd.amount ELSE 0 END), 0) as credit')
            ->first();

        $explicit = DB::connection('company')
            ->table('account_balances')
            ->whereIn('company_account_id', $cashIds)
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "D" THEN opening_balance ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "C" THEN opening_balance ELSE 0 END), 0) as credit')
            ->first();

        return ((int) ($explicit->debit ?? 0) + (int) ($movement->debit ?? 0))
            - ((int) ($explicit->credit ?? 0) + (int) ($movement->credit ?? 0));
    }

    /**
     * @param  Collection<int, object>  $accounts
     * @return array<int, int>
     */
    private function cashOrBankIds(Collection $accounts): array
    {
        $ids = [];
        foreach ($accounts as $account) {
            if ($this->isCashOrBank((string) ($account->code ?? ''), (string) ($account->alias ?? ''))) {
                $ids[] = (int) $account->id;
            }
        }

        return $ids;
    }

    private function isCashOrBank(string $code, string $alias): bool
    {
        return stripos($code, 'cash') !== false
            || stripos($alias, 'cash') !== false
            || stripos($code, 'bank') !== false
            || stripos($alias, 'bank') !== false;
    }

    /**
     * @return array{inflow: int, outflow: int, net: int, lines: array<string, array{code: string|null, name: string, amount: int}>}
     */
    private function emptySection(): array
    {
        return ['inflow' => 0, 'outflow' => 0, 'net' => 0, 'lines' => []];
    }

    /**
     * @param  array{inflow: int, outflow: int, net: int, lines: array<string, array{code: string|null, name: string, amount: int}>}  $section
     * @return array{inflow: int, outflow: int, net: int, lines: array<int, array{code: string|null, name: string, amount: int}>}
     */
    private function finalizeSection(array $section): array
    {
        return [
            'inflow' => $section['inflow'],
            'outflow' => $section['outflow'],
            'net' => $section['net'],
            'lines' => array_values(array_filter(
                $section['lines'],
                fn (array $line): bool => $line['amount'] !== 0,
            )),
        ];
    }

    /**
     * Base currency code for the company (falls back to NPR when unset).
     */
    private function currencyCode(): string
    {
        $code = DB::connection('company')->table('currencies')->orderBy('id')->value('code');

        return is_string($code) && $code !== '' ? $code : 'NPR';
    }
}
