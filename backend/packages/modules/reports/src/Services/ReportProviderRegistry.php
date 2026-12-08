<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

/**
 * Resolves a report key to its data provider. The render controller uses this
 * so an export/print request reuses the exact same aggregation as the screen —
 * one source of truth per report.
 */
class ReportProviderRegistry
{
    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->map());
    }

    public function has(string $key): bool
    {
        return isset($this->map()[$this->normalize($key)]);
    }

    /**
     * Build a report's data by key.
     *
     * Accepts both kebab-case (`trial-balance`, the route/registry form) and
     * snake_case (`trial_balance`, the `report_definitions` catalog form).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function build(string $key, array $params): array
    {
        $key = $this->normalize($key);

        $class = $this->map()[$key] ?? null;

        if ($class === null) {
            throw new \InvalidArgumentException("Unknown report key [{$key}].");
        }

        /** @var object $provider */
        $provider = app($class);

        $from = $params['from'] ?? null;
        $to = $params['to'] ?? null;

        return match ($key) {
            'ledger' => $provider->build(
                (int) $params['company_account_id'],
                $from,
                $to,
            ),
            'stock-ledger' => $provider->build(
                (int) $params['item_id'],
                $from,
                $to,
            ),
            'balance-sheet' => $provider->build($to),
            'stock-summary' => $provider->build(
                isset($params['branch_id']) ? (int) $params['branch_id'] : null,
            ),
            'low-stock' => $provider->build(
                isset($params['branch_id']) ? (int) $params['branch_id'] : null,
            ),
            'stock-valuation' => $provider->build(
                isset($params['branch_id']) ? (int) $params['branch_id'] : null,
                (bool) ($params['include_zero'] ?? false),
            ),
            'batch-expiry' => $provider->build(
                isset($params['branch_id']) ? (int) $params['branch_id'] : null,
                isset($params['within_days']) ? (int) $params['within_days'] : null,
                (bool) ($params['include_depleted'] ?? false),
            ),
            'annexure-13' => $provider->annexure13($from, $to),
            'maskewari' => $provider->maskewari($from, $to),
            'one-lakh-above' => $provider->oneLakhAbove($from, $to),
            'tds-register' => $provider->tdsRegister($from, $to),
            'inventory-turnover' => $provider->build(
                isset($params['branch_id']) ? (int) $params['branch_id'] : null,
                $from,
                $to,
                isset($params['class']) ? (string) $params['class'] : null,
            ),
            'demand-forecast' => $provider->build(
                isset($params['branch_id']) ? (int) $params['branch_id'] : null,
                (int) ($params['lookback_days'] ?? 90),
                (int) ($params['lead_time_days'] ?? 7),
            ),
            default => $provider->build($from, $to),
        };
    }

    /**
     * Canonicalize a report key to the kebab-case registry form.
     */
    private function normalize(string $key): string
    {
        return str_replace('_', '-', $key);
    }

    /**
     * @return array<string, class-string>
     */
    private function map(): array
    {
        return [
            'trial-balance' => TrialBalanceReport::class,
            'ledger' => LedgerReport::class,
            'day-book' => DayBookReport::class,
            'cash-book' => CashBookReport::class,
            'profit-loss' => ProfitLossReport::class,
            'balance-sheet' => BalanceSheetReport::class,
            'vat-summary' => VatSummaryReport::class,
            'stock-summary' => StockSummaryReport::class,
            'stock-ledger' => StockLedgerReport::class,
            'low-stock' => LowStockReport::class,
            'stock-valuation' => StockValuationReport::class,
            'batch-expiry' => BatchExpiryReport::class,
            'sales-register' => SalesRegisterReport::class,
            'annexure-13' => IrdStatutoryReports::class,
            'maskewari' => IrdStatutoryReports::class,
            'one-lakh-above' => IrdStatutoryReports::class,
            'tds-register' => IrdStatutoryReports::class,
            'cash-flow' => CashFlowStatementReport::class,
            'inventory-turnover' => InventoryTurnoverReport::class,
            'demand-forecast' => DemandForecastReport::class,
        ];
    }
}
