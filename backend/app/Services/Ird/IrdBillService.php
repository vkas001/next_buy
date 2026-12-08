<?php

declare(strict_types=1);

namespace App\Services\Ird;

use App\Models\Tenant\Cbms\CbmsLog;
use App\Models\Tenant\Ird\IrdBill;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Materializes posted/cancelled sales documents into the immutable `ird_bills`
 * fiscal register (see v2-ird-design.md §2). `insertOrIgnore` only — existing
 * fiscal snapshots are never rewritten. Sync status is overlaid from
 * `cbms_logs` at read time and never stored on the bill (R52: fall back to
 * `is_sync_with_ird` only when no CBMS log exists).
 */
class IrdBillService
{
    /**
     * Import any missing posted/cancelled snapshots. Idempotent.
     */
    public function refresh(): int
    {
        $materialized = 0;

        SalesDocument::query()
            ->whereIn('document_status', ['posted', 'cancelled'])
            ->orderBy('id')
            ->chunkById(500, function ($documents) use (&$materialized): void {
                foreach ($documents as $document) {
                    if ($this->materialize($document)) {
                        $materialized++;
                    }
                }
            });

        return $materialized;
    }

    public function materializePostedDocument(SalesDocument $document): bool
    {
        return $this->materialize($document);
    }

    public function materializeCancelledDocument(SalesDocument $document): bool
    {
        return $this->materialize($document);
    }

    /**
     * synced / failed / not_synced from the latest CBMS log; falls back to the
     * legacy boolean only when no log exists.
     */
    public function syncStatus(IrdBill $bill): string
    {
        $log = CbmsLog::query()
            ->where('document_type', SalesDocument::class)
            ->where('document_id', $bill->id)
            ->latest('id')
            ->first();

        if ($log !== null) {
            return match ($log->status) {
                'synced' => 'synced',
                'failed' => 'failed',
                default => 'not_synced',
            };
        }

        return $bill->is_sync_with_ird ? 'synced' : 'not_synced';
    }

    private function materialize(SalesDocument $document): bool
    {
        if (! in_array($document->document_status, ['posted', 'cancelled'], true)) {
            return false;
        }

        [$customerName, $customerPan] = $this->customer($document->company_customer_id);

        $inserted = IrdBill::query()->insertOrIgnore([
            'id' => (int) $document->id,
            'branch_id' => $document->branch_id,
            'fiscal_year' => $this->fiscalYearLabel($document->fiscal_year_id),
            'fiscal_year_id' => $document->fiscal_year_id,
            'bill_date_np' => null,
            'bill_no' => (string) $document->document_number,
            'customer_name' => $customerName,
            'customer_pan' => $customerPan,
            'bill_date' => $document->document_date,
            'amount' => (int) $document->total_amount,
            'discount' => (int) $document->discount_amount,
            'taxable_amount' => (int) $document->subtotal - (int) $document->discount_amount,
            'tax_amount' => (int) $document->tax_amount,
            'total_amount' => (int) $document->total_amount,
            'is_bill_active' => $document->document_status === 'posted',
            'entered_by' => $document->created_by_user_id !== null ? (string) $document->created_by_user_id : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $inserted > 0;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function customer(?int $customerId): array
    {
        if ($customerId === null || ! Schema::connection('company')->hasTable('company_customers')) {
            return [null, null];
        }

        $row = DB::connection('company')
            ->table('company_customers')
            ->where('id', $customerId)
            ->first(['name', 'pan']);

        return [$row->name ?? null, $row->pan ?? null];
    }

    private function fiscalYearLabel(?int $fiscalYearId): ?string
    {
        if ($fiscalYearId === null || ! Schema::connection('company')->hasTable('fiscal_years')) {
            return null;
        }

        $name = DB::connection('company')->table('fiscal_years')->where('id', $fiscalYearId)->value('name');

        return is_string($name) ? $name : null;
    }
}
