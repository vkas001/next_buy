<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vendor performance — read-only aggregates (inventory design §15 analytics).
 *
 * Lead time (PO order date → GRN receipt date), fill rate (accepted / ordered),
 * and defect / return ratios, per supplier. Every metric is a single grouped
 * SQL aggregate on the company connection; supplier names come from the tenant
 * account table in one extra query (no N+1).
 */
final class VendorPerformanceService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function summary(?int $supplierAccountId = null): array
    {
        $orders = $this->orders($supplierAccountId);
        $receipts = $this->receipts($supplierAccountId);
        $returns = $this->returns($supplierAccountId);
        $leadTimes = $this->leadTimes($supplierAccountId);

        $ids = $orders->keys()
            ->merge($receipts->keys())
            ->merge($returns->keys())
            ->merge(array_keys($leadTimes));

        if ($supplierAccountId !== null) {
            $ids->push($supplierAccountId);
        }

        $ids = $ids->map(fn ($id): int => (int) $id)->unique()->values();

        $names = $ids->isEmpty()
            ? collect()
            : Account::query()->whereIn('id', $ids->all())->pluck('name', 'id');

        $rows = [];

        foreach ($ids as $id) {
            $order = $orders->get($id);
            $receipt = $receipts->get($id);
            $return = $returns->get($id);

            $ordered = (float) ($order->ordered_quantity ?? 0);
            $received = (float) ($receipt->received_quantity ?? 0);
            $accepted = (float) ($receipt->accepted_quantity ?? 0);
            $rejected = (float) ($receipt->rejected_quantity ?? 0);
            $returned = (float) ($return->returned_quantity ?? 0);

            $rows[] = [
                'supplier_account_id' => $id,
                'supplier_name' => $names[$id] ?? null,
                'po_count' => (int) ($order->po_count ?? 0),
                'ordered_quantity' => round($ordered, 3),
                'ordered_value' => (int) ($order->ordered_value ?? 0),
                'received_quantity' => round($received, 3),
                'accepted_quantity' => round($accepted, 3),
                'rejected_quantity' => round($rejected, 3),
                'returned_quantity' => round($returned, 3),
                'avg_lead_time_days' => $leadTimes[$id]['avg'] ?? null,
                'fill_rate' => $ordered > 0 ? round($accepted / $ordered, 4) : null,
                'defect_ratio' => $received > 0 ? round($rejected / $received, 4) : null,
                'return_ratio' => $accepted > 0 ? round($returned / $accepted, 4) : null,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['ordered_value'] <=> $a['ordered_value']);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forSupplier(int $supplierAccountId): ?array
    {
        return $this->summary($supplierAccountId)[0] ?? null;
    }

    /**
     * @return Collection<int, object>
     */
    private function orders(?int $supplierAccountId): Collection
    {
        return DB::connection('company')->table('purchase_orders as po')
            ->join('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->where('po.status', '!=', 'cancelled')
            ->when($supplierAccountId !== null, fn ($query) => $query->where('po.supplier_account_id', $supplierAccountId))
            ->groupBy('po.supplier_account_id')
            ->selectRaw('po.supplier_account_id as supplier_account_id, COUNT(DISTINCT po.id) as po_count, COALESCE(SUM(poi.quantity_ordered), 0) as ordered_quantity, COALESCE(SUM(poi.total_amount), 0) as ordered_value')
            ->get()
            ->keyBy('supplier_account_id');
    }

    /**
     * @return Collection<int, object>
     */
    private function receipts(?int $supplierAccountId): Collection
    {
        return DB::connection('company')->table('good_receipt_notes as grn')
            ->join('good_receipt_items as gi', 'gi.good_receipt_note_id', '=', 'grn.id')
            ->where('grn.status', 'confirmed')
            ->when($supplierAccountId !== null, fn ($query) => $query->where('grn.supplier_account_id', $supplierAccountId))
            ->groupBy('grn.supplier_account_id')
            ->selectRaw('grn.supplier_account_id as supplier_account_id, COALESCE(SUM(gi.quantity_received), 0) as received_quantity, COALESCE(SUM(gi.quantity_accepted), 0) as accepted_quantity, COALESCE(SUM(gi.quantity_rejected), 0) as rejected_quantity')
            ->get()
            ->keyBy('supplier_account_id');
    }

    /**
     * @return Collection<int, object>
     */
    private function returns(?int $supplierAccountId): Collection
    {
        return DB::connection('company')->table('purchase_returns as pr')
            ->join('purchase_return_items as pri', 'pri.purchase_return_id', '=', 'pr.id')
            ->where('pr.status', 'posted')
            ->when($supplierAccountId !== null, fn ($query) => $query->where('pr.supplier_account_id', $supplierAccountId))
            ->groupBy('pr.supplier_account_id')
            ->selectRaw('pr.supplier_account_id as supplier_account_id, COALESCE(SUM(pri.quantity), 0) as returned_quantity')
            ->get()
            ->keyBy('supplier_account_id');
    }

    /**
     * Average days from PO order date to GRN receipt date, per supplier.
     *
     * @return array<int, array{avg: float|null, count: int}>
     */
    private function leadTimes(?int $supplierAccountId): array
    {
        $rows = DB::connection('company')->table('good_receipt_notes as grn')
            ->join('purchase_orders as po', 'grn.purchase_order_id', '=', 'po.id')
            ->where('grn.status', 'confirmed')
            ->whereNotNull('grn.purchase_order_id')
            ->when($supplierAccountId !== null, fn ($query) => $query->where('grn.supplier_account_id', $supplierAccountId))
            ->get(['grn.supplier_account_id', 'grn.receipt_date', 'po.order_date']);

        $totals = [];

        foreach ($rows as $row) {
            if ($row->receipt_date === null || $row->order_date === null) {
                continue;
            }

            $days = (strtotime((string) $row->receipt_date) - strtotime((string) $row->order_date)) / 86400;
            $id = (int) $row->supplier_account_id;

            $totals[$id] ??= ['total' => 0.0, 'count' => 0];
            $totals[$id]['total'] += $days;
            $totals[$id]['count']++;
        }

        $result = [];

        foreach ($totals as $id => $agg) {
            $result[$id] = [
                'avg' => $agg['count'] > 0 ? round($agg['total'] / $agg['count'], 2) : null,
                'count' => $agg['count'],
            ];
        }

        return $result;
    }
}
