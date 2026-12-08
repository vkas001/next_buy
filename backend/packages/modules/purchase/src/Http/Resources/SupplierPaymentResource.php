<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_no' => $this->payment_no,
            'fiscal_year_id' => $this->fiscal_year_id,
            'supplier_account_id' => $this->supplier_account_id,
            // The frontend contract calls the supplier account `supplier_id`.
            'supplier_id' => $this->supplier_account_id,
            'payment_date' => $this->payment_date?->toDateString(),
            'payment_method_id' => $this->payment_method_id,
            'cash_bank_account_id' => $this->cash_bank_account_id,
            // Money is integer minor units (paisa).
            'amount' => (int) $this->amount,
            'reference_no' => $this->reference_no,
            'notes' => $this->notes,
            'status' => $this->status,
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            'created_by' => $this->created_by,
            'posted_by' => $this->posted_by,
            'posted_at' => $this->posted_at?->toISOString(),
            'cancelled_by' => $this->cancelled_by,
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'allocated_amount' => $this->whenLoaded('allocations', fn () => (int) $this->allocations->sum('amount'), 0),
            'unallocated_amount' => $this->whenLoaded('allocations', fn () => (int) $this->amount - (int) $this->allocations->sum('amount'), 0),
            'allocations' => SupplierPaymentAllocationResource::collection($this->whenLoaded('allocations')),
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'code' => $this->supplier->code,
                'alias' => $this->supplier->alias,
                'print_name' => $this->supplier->print_name,
            ] : null),
            'cash_bank_account' => $this->whenLoaded('cashBankAccount', fn () => $this->cashBankAccount ? [
                'id' => $this->cashBankAccount->id,
                'name' => $this->cashBankAccount->name,
                'code' => $this->cashBankAccount->code,
            ] : null),
            'is_draft' => $this->status === 'draft',
            'is_posted' => $this->status === 'posted',
            'is_cancelled' => $this->status === 'cancelled',
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
