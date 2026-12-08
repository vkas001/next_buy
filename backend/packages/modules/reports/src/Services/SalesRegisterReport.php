<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Sales register: posted sales documents within a date range, ordered by
 * document date then id, with the document type name and the customer account
 * code. All money columns are integer minor units.
 *
 * One joined query (no N+1). Company isolation is by database — this runs on
 * the `company` connection.
 */
class SalesRegisterReport
{
    /**
     * @return array{
     *     from: string|null,
     *     to: string,
     *     rows: array<int, array{id: int, document_number: string, date: string, type: string|null, customer: string|null, subtotal: int, discount: int, tax: int, total: int, is_pos: bool}>,
     *     totals: array{subtotal: int, discount: int, tax: int, total: int}
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

        $rows = DB::connection('company')
            ->table('sales_documents as sd')
            ->leftJoin('sales_document_types as sdt', 'sdt.id', '=', 'sd.sales_document_type_id')
            ->leftJoin('company_accounts as ca', 'ca.id', '=', 'sd.company_customer_id')
            ->where('sd.document_status', 'posted')
            ->when($from, fn ($q) => $q->whereDate('sd.document_date', '>=', $from))
            ->whereDate('sd.document_date', '<=', $to)
            ->orderBy('sd.document_date')
            ->orderBy('sd.id')
            ->get([
                'sd.id as id',
                'sd.document_number as document_number',
                'sd.document_date as date',
                'sdt.name as type',
                'ca.code as customer',
                'sd.subtotal as subtotal',
                'sd.discount_amount as discount',
                'sd.tax_amount as tax',
                'sd.total_amount as total',
                'sd.is_pos as is_pos',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'document_number' => (string) $row->document_number,
                'date' => (string) $row->date,
                'type' => $row->type,
                'customer' => $row->customer,
                'subtotal' => (int) $row->subtotal,
                'discount' => (int) $row->discount,
                'tax' => (int) $row->tax,
                'total' => (int) $row->total,
                'is_pos' => (bool) $row->is_pos,
            ])
            ->all();

        return [
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'totals' => [
                'subtotal' => array_sum(array_column($rows, 'subtotal')),
                'discount' => array_sum(array_column($rows, 'discount')),
                'tax' => array_sum(array_column($rows, 'tax')),
                'total' => array_sum(array_column($rows, 'total')),
            ],
        ];
    }
}
