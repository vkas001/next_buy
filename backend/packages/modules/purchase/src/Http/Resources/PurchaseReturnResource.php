<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'return_number' => $this->return_number,
            'fiscal_year_id' => $this->fiscal_year_id,
            'purchase_bill_id' => $this->purchase_bill_id,
            'supplier_account_id' => $this->supplier_account_id,
            // The frontend contract calls the supplier account `supplier_id`.
            'supplier_id' => $this->supplier_account_id,
            'return_date' => $this->return_date?->toDateString(),
            'supplier_note_number' => $this->supplier_note_number,
            'supplier_note_date' => $this->supplier_note_date?->toDateString(),
            'reason' => $this->reason,
            'reference_no' => $this->reference_no,
            'narration' => $this->narration,
            'status' => $this->status,
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            'reverse_tds' => (bool) $this->reverse_tds,
            'tds_amount' => (int) $this->tds_amount,
            // Money is integer minor units (paisa).
            'gross_amount' => (int) $this->gross_amount,
            'discount_amount' => (int) $this->discount_amount,
            'taxable_amount' => (int) $this->taxable_amount,
            'tax_amount' => (int) $this->tax_amount,
            'bill_sundry_amount' => (int) $this->bill_sundry_amount,
            'round_off' => (int) $this->round_off,
            'grand_total' => (int) $this->grand_total,
            'voucher_id' => $this->voucher_id,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'posted_by' => $this->posted_by,
            'posted_at' => $this->posted_at?->toISOString(),
            'reversed_at' => $this->reversed_at?->toISOString(),
            'reversed_by' => $this->reversed_by,
            'reversal_voucher_id' => $this->reversal_voucher_id,
            'reversal_reason' => $this->reversal_reason,
            'items' => PurchaseReturnItemResource::collection($this->whenLoaded('items')),
            'purchase_bill' => $this->whenLoaded('purchaseBill', fn () => $this->purchaseBill ? [
                'id' => $this->purchaseBill->id,
                'bill_no' => $this->purchaseBill->bill_no,
                'bill_date' => $this->purchaseBill->bill_date?->toDateString(),
                'status' => $this->purchaseBill->status,
                'grand_total' => (int) $this->purchaseBill->grand_total,
            ] : null),
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'code' => $this->supplier->code,
            ] : null),
            'voucher' => $this->whenLoaded('voucher', fn () => $this->voucher ? [
                'id' => $this->voucher->id,
                'number' => $this->voucher->number,
                'date' => $this->voucher->date?->toDateString(),
            ] : null),
            'is_draft' => $this->status === 'draft',
            'is_posted' => $this->status === 'posted',
            'is_reversed' => $this->status === 'reversed',
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
