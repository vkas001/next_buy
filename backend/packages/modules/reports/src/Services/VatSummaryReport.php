<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VAT summary for a period: output VAT from posted sales documents and — when
 * the purchase module's `purchase_bills` table is present in the company DB —
 * input VAT from posted purchase bills, aggregated by month in a single GROUP BY
 * per source (no N+1). All figures are integer minor units.
 *
 * `net_vat = output.vat - input.vat`. When the purchase tables are unavailable
 * the report is output-only and returns a `note` explaining that (see the
 * reporting design: input VAT requires the purchase module).
 */
class VatSummaryReport
{
    /**
     * @return array{
     *     from: string|null,
     *     to: string,
     *     currency_code: string,
     *     rows: array<int, array{period: string, output_taxable: int, output_vat: int, input_taxable: int, input_vat: int, net_vat: int}>,
     *     output: array{taxable: int, vat: int},
     *     input: array{taxable: int, vat: int},
     *     net_vat: int,
     *     note: string|null
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();
        $company = DB::connection('company');

        $hasSales = Schema::connection('company')->hasTable('sales_documents');
        $hasPurchase = Schema::connection('company')->hasTable('purchase_bills');

        $outputTotals = ['taxable' => 0, 'vat' => 0];
        $inputTotals = ['taxable' => 0, 'vat' => 0];
        $outputByMonth = collect();
        $inputByMonth = collect();

        if ($hasSales) {
            $outputTotals = $this->totals($company->table('sales_documents'), 'document_date', $from, $to);
            $outputByMonth = $this->monthly($company->table('sales_documents'), 'document_date', $from, $to);
        }

        if ($hasPurchase) {
            $inputTotals = $this->totals($company->table('purchase_bills'), 'bill_date', $from, $to);
            $inputByMonth = $this->monthly($company->table('purchase_bills'), 'bill_date', $from, $to);
        }

        $periods = $outputByMonth->keys()->merge($inputByMonth->keys())->unique()->sort()->values();

        $rows = $periods->map(function (string $period) use ($outputByMonth, $inputByMonth): array {
            $out = $outputByMonth[$period] ?? null;
            $in = $inputByMonth[$period] ?? null;

            $outputVat = (int) ($out->vat ?? 0);
            $inputVat = (int) ($in->vat ?? 0);

            return [
                'period' => $period,
                'output_taxable' => (int) ($out->taxable ?? 0),
                'output_vat' => $outputVat,
                'input_taxable' => (int) ($in->taxable ?? 0),
                'input_vat' => $inputVat,
                'net_vat' => $outputVat - $inputVat,
            ];
        })->values()->all();

        return [
            'from' => $from,
            'to' => $to,
            'currency_code' => $this->currencyCode(),
            'rows' => $rows,
            'output' => $outputTotals,
            'input' => $inputTotals,
            'net_vat' => $outputTotals['vat'] - $inputTotals['vat'],
            'note' => $hasPurchase
                ? null
                : 'Input VAT is unavailable: the purchase module is not installed for this company, so only output VAT is reported.',
        ];
    }

    /**
     * Posted document totals for a period.
     *
     * @param  Builder  $query
     * @return array{taxable: int, vat: int}
     */
    private function totals($query, string $dateColumn, ?string $from, ?string $to): array
    {
        $statusColumn = $dateColumn === 'bill_date' ? 'status' : 'document_status';

        $row = $query
            ->where($statusColumn, 'posted')
            ->when($from, fn ($q) => $q->where($dateColumn, '>=', $from))
            ->where($dateColumn, '<=', $to)
            ->selectRaw('COALESCE(SUM(subtotal), 0) as taxable')
            ->selectRaw('COALESCE(SUM(tax_'.($dateColumn === 'bill_date' ? 'total' : 'amount').'), 0) as vat')
            ->first();

        return [
            'taxable' => (int) ($row->taxable ?? 0),
            'vat' => (int) ($row->vat ?? 0),
        ];
    }

    /**
     * Posted document totals grouped by calendar month (driver-aware date formatting).
     *
     * @param  Builder  $query
     * @return Collection<string, object>
     */
    private function monthly($query, string $dateColumn, ?string $from, ?string $to): Collection
    {
        $statusColumn = $dateColumn === 'bill_date' ? 'status' : 'document_status';
        $month = $this->monthExpression($dateColumn);

        return $query
            ->where($statusColumn, 'posted')
            ->when($from, fn ($q) => $q->where($dateColumn, '>=', $from))
            ->where($dateColumn, '<=', $to)
            ->groupByRaw($month)
            ->selectRaw($month.' as period')
            ->selectRaw('COALESCE(SUM(subtotal), 0) as taxable')
            ->selectRaw('COALESCE(SUM(tax_'.($dateColumn === 'bill_date' ? 'total' : 'amount').'), 0) as vat')
            ->get()
            ->keyBy('period');
    }

    /**
     * SQL expression that renders a date column as `YYYY-MM`.
     */
    private function monthExpression(string $column): string
    {
        return match (DB::connection('company')->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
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
