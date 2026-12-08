<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Models\Tenant\Terminal\TerminalSession;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Illuminate\Support\Facades\DB;

/**
 * Z-Report (retail plan P6): a read-only reconciliation over a terminal
 * session's posted sales and payments, produced at close.
 *
 * It reuses the reconciliation figures `TerminalSessionService::close` stored
 * on the session (opening/expected/counted cash, variance) and aggregates the
 * live session data: tenders by type, gross/discount/tax totals, voids and
 * returns. No new state is written — the report is always derived from the
 * session's documents and payments. Money is integer minor units.
 */
final class ZReportService
{
    /**
     * @return array<string, mixed>
     */
    public function forSession(TerminalSession $session): array
    {
        $customer = DB::connection('company');

        $documentIds = $customer->table('terminal_session_sales')
            ->where('terminal_session_id', (int) $session->id)
            ->pluck('sales_document_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        return [
            'session' => [
                'id' => (int) $session->id,
                'session_number' => $session->session_number,
                'terminal_id' => $session->terminal_id === null ? null : (int) $session->terminal_id,
                'status' => $session->status,
                'opened_at' => $session->started_at?->toISOString(),
                'closed_at' => $session->ended_at?->toISOString(),
                'opening_cash' => (int) $session->opening_cash_amount,
                'expected_cash' => (int) $session->expected_cash_amount,
                'counted_cash' => (int) $session->closing_cash_amount,
                'cash_variance' => (int) $session->cash_difference,
            ],
            'totals' => $this->totals($customer, $documentIds),
            'tenders' => $this->tenders($customer, (int) $session->id),
            'voids' => $this->voids($customer, $documentIds),
            'returns' => $this->returns($customer, $documentIds),
        ];
    }

    /**
     * @param  array<int, int>  $documentIds
     * @return array<string, int>
     */
    private function totals(mixed $connection, array $documentIds): array
    {
        $row = $connection->table('sales_documents')
            ->whereIn('id', $documentIds)
            ->where('document_status', 'posted')
            ->selectRaw(
                'COUNT(*) as document_count, '
                .'COALESCE(SUM(total_amount), 0) as total_amount, '
                .'COALESCE(SUM(subtotal), 0) as subtotal, '
                .'COALESCE(SUM(discount_amount), 0) as discount_amount, '
                .'COALESCE(SUM(tax_amount), 0) as tax_amount'
            )
            ->first();

        $subtotal = (int) ($row->subtotal ?? 0);
        $discount = (int) ($row->discount_amount ?? 0);
        $tax = (int) ($row->tax_amount ?? 0);

        return [
            'document_count' => (int) ($row->document_count ?? 0),
            'gross_amount' => $subtotal,
            'discount_amount' => $discount,
            'taxable_amount' => $subtotal - $discount,
            'tax_amount' => $tax,
            'total_amount' => (int) ($row->total_amount ?? 0),
        ];
    }

    /**
     * Tenders grouped by payment type for the session's successful payments.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tenders(mixed $connection, int $sessionId): array
    {
        return $connection->table('sales_payments as p')
            ->join('terminal_session_sales as s', 's.sales_document_id', '=', 'p.sales_document_id')
            ->where('s.terminal_session_id', $sessionId)
            ->whereIn('p.payment_status', SalesPayment::STATUSES_THAT_COUNT_AS_PAID)
            ->groupBy('p.payment_type')
            ->selectRaw('p.payment_type as tender_type, COUNT(*) as payment_count, COALESCE(SUM(p.amount), 0) as total_amount')
            ->orderBy('p.payment_type')
            ->get()
            ->map(static fn ($row): array => [
                'tender_type' => (string) $row->tender_type,
                'payment_count' => (int) $row->payment_count,
                'total_amount' => (int) $row->total_amount,
            ])
            ->all();
    }

    /**
     * @param  array<int, int>  $documentIds
     * @return array<string, int>
     */
    private function voids(mixed $connection, array $documentIds): array
    {
        $row = $connection->table('sales_documents')
            ->whereIn('id', $documentIds)
            ->where(function ($query): void {
                $query->where('document_status', 'cancelled')->orWhereNotNull('cancelled_at');
            })
            ->selectRaw('COUNT(*) as void_count, COALESCE(SUM(total_amount), 0) as total_amount')
            ->first();

        return [
            'count' => (int) ($row->void_count ?? 0),
            'amount' => (int) ($row->total_amount ?? 0),
        ];
    }

    /**
     * @param  array<int, int>  $documentIds
     * @return array<string, int>
     */
    private function returns(mixed $connection, array $documentIds): array
    {
        if ($documentIds === []) {
            return ['count' => 0, 'amount' => 0];
        }

        $row = $connection->table('sales_documents')
            ->whereIn('parent_document_id', $documentIds)
            ->where('document_status', 'posted')
            ->selectRaw('COUNT(*) as return_count, COALESCE(SUM(total_amount), 0) as total_amount')
            ->first();

        return [
            'count' => (int) ($row->return_count ?? 0),
            'amount' => (int) ($row->total_amount ?? 0),
        ];
    }
}
