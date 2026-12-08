<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IRD statutory registers for Nepal (see `v2-ird-design.md` §8): Annexure 13
 * (VAT return summary), the One-Lakh-Above register, the Maskewari monthly
 * return, and the TDS/withholding register. Read-only aggregates over the posted
 * sales/purchase documents and tax data — no new tables. Money is integer minor
 * units; NPR 1 lakh = 10,000,000 paisa.
 */
class IrdStatutoryReports
{
    /** NPR 1,00,000 in paisa. */
    private const ONE_LAKH_MINOR = 10_000_000;

    public function __construct(private readonly VatSummaryReport $vatSummary) {}

    /**
     * Annexure 13 — periodic VAT return: output/input taxable + VAT and net,
     * with monthly rows.
     *
     * @return array<string, mixed>
     */
    public function annexure13(?string $from = null, ?string $to = null): array
    {
        $vat = $this->vatSummary->build($from, $to);

        return [
            'register' => 'annexure_13',
            'from' => $vat['from'],
            'to' => $vat['to'],
            'currency_code' => $vat['currency_code'],
            'output' => $vat['output'],
            'input' => $vat['input'],
            'net_vat' => $vat['net_vat'],
            'rows' => $vat['rows'],
            'note' => $vat['note'],
        ];
    }

    /**
     * Maskewari — monthly condensed taxable movement (sales + purchases) with VAT.
     *
     * @return array<string, mixed>
     */
    public function maskewari(?string $from = null, ?string $to = null): array
    {
        $vat = $this->vatSummary->build($from, $to);

        return [
            'register' => 'maskewari',
            'from' => $vat['from'],
            'to' => $vat['to'],
            'currency_code' => $vat['currency_code'],
            'rows' => array_map(fn (array $row): array => [
                'period' => $row['period'],
                'sales_taxable' => $row['output_taxable'],
                'sales_vat' => $row['output_vat'],
                'purchase_taxable' => $row['input_taxable'],
                'purchase_vat' => $row['input_vat'],
                'net_vat' => $row['net_vat'],
            ], $vat['rows']),
            'note' => $vat['note'],
        ];
    }

    /**
     * One-Lakh-Above register — customers and suppliers whose total posted
     * turnover in the period reaches NPR 1,00,000.
     *
     * @return array<string, mixed>
     */
    public function oneLakhAbove(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();
        $company = DB::connection('company');

        $customers = [];
        $suppliers = [];

        if (Schema::connection('company')->hasTable('sales_documents')) {
            $customers = $company->table('sales_documents')
                ->where('document_status', 'posted')
                ->when($from, fn ($q) => $q->where('document_date', '>=', $from))
                ->where('document_date', '<=', $to)
                ->groupBy('company_customer_id')
                ->havingRaw('SUM(subtotal) >= ?', [self::ONE_LAKH_MINOR])
                ->selectRaw('company_customer_id as party_id, COUNT(*) as documents, SUM(subtotal) as taxable, SUM(tax_amount) as vat, SUM(grand_total) as total')
                ->get()
                ->map(fn ($row): array => [
                    'party_type' => 'customer',
                    'party_id' => $row->party_id !== null ? (int) $row->party_id : null,
                    'documents' => (int) $row->documents,
                    'taxable' => (int) $row->taxable,
                    'vat' => (int) $row->vat,
                    'total' => (int) $row->total,
                ])
                ->all();
        }

        if (Schema::connection('company')->hasTable('purchase_bills')) {
            $suppliers = $company->table('purchase_bills')
                ->where('status', 'posted')
                ->when($from, fn ($q) => $q->where('bill_date', '>=', $from))
                ->where('bill_date', '<=', $to)
                ->groupBy('supplier_account_id')
                ->havingRaw('SUM(subtotal) >= ?', [self::ONE_LAKH_MINOR])
                ->selectRaw('supplier_account_id as party_id, COUNT(*) as documents, SUM(subtotal) as taxable, SUM(tax_total) as vat, SUM(grand_total) as total')
                ->get()
                ->map(fn ($row): array => [
                    'party_type' => 'supplier',
                    'party_id' => $row->party_id !== null ? (int) $row->party_id : null,
                    'documents' => (int) $row->documents,
                    'taxable' => (int) $row->taxable,
                    'vat' => (int) $row->vat,
                    'total' => (int) $row->total,
                ])
                ->all();
        }

        return [
            'register' => 'one_lakh_above',
            'from' => $from,
            'to' => $to,
            'threshold_minor' => self::ONE_LAKH_MINOR,
            'customers' => $customers,
            'suppliers' => $suppliers,
        ];
    }

    /**
     * TDS / withholding register — ETDS entries for the period (empty when the
     * tax module's TDS table is not present).
     *
     * @return array<string, mixed>
     */
    public function tdsRegister(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();
        $company = DB::connection('company');

        if (! Schema::connection('company')->hasTable('tds_entries')) {
            return [
                'register' => 'tds_register',
                'from' => $from,
                'to' => $to,
                'rows' => [],
                'note' => 'No TDS entries: the TDS table is not present for this company.',
            ];
        }

        $rows = $company->table('tds_entries')
            ->when($from, fn ($q) => $q->where('entry_date', '>=', $from))
            ->where('entry_date', '<=', $to)
            ->orderBy('entry_date')
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'entry_date' => (string) $row->entry_date,
                'tds_category_id' => $row->tds_category_id !== null ? (int) $row->tds_category_id : null,
                'base_amount' => (int) ($row->base_amount ?? 0),
                'rate' => $row->rate ?? null,
                'tds_amount' => (int) ($row->tds_amount ?? 0),
                'reference' => $row->reference ?? null,
            ])
            ->all();

        return [
            'register' => 'tds_register',
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'total_tds' => array_sum(array_column($rows, 'tds_amount')),
        ];
    }
}
