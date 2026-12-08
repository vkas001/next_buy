<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'fiscal_year_id' => $this->fiscal_year_id,
            'branch_id' => $this->branch_id,
            'customer_id' => $this->customer_id,
            'account_id' => $this->account_id,
            'sales_person_id' => $this->sales_person_id,
            'sales_document_type_id' => $this->sales_document_type_id,
            'parent_document_id' => $this->parent_document_id,
            'created_by_user_id' => $this->created_by_user_id,
            'document_status' => $this->document_status,
            'document_date' => $this->document_date?->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'expected_delivery_date' => $this->expected_delivery_date?->toDateString(),
            'delivery_date' => $this->delivery_date?->toDateString(),
            'invoice_date' => $this->invoice_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'payment_terms' => $this->payment_terms,
            'credit_days' => (int) ($this->credit_days ?? 0),
            'reference_no' => $this->reference_no,
            'series' => $this->series,
            'shipping_address' => $this->shipping_address,
            'billing_address' => $this->billing_address,
            'is_pos' => (bool) $this->is_pos,
            'terminal_session_id' => $this->terminal_session_id === null ? null : (int) $this->terminal_session_id,
            'is_return' => $this->parent_document_id !== null,
            'voucher_id' => $this->voucher_id === null ? null : (int) $this->voucher_id,
            'posted_at' => $this->posted_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancellation_reason' => $this->cancellation_reason,
            // Money-precision snapshot (R58/R59): frozen when the document was
            // created so a later currency-setting change never reinterprets it.
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            // Money is integer scaled units (skill R58).
            'subtotal' => (int) $this->subtotal,
            'discount_amount' => (int) $this->discount_amount,
            'tax_amount' => (int) $this->tax_amount,
            'bill_sundry_amount' => (int) $this->bill_sundry_amount,
            'shipping_charge' => (int) $this->shipping_charge,
            'round_off' => (int) $this->round_off,
            'total_amount' => (int) $this->total_amount,
            'amount_paid' => (int) $this->amount_paid,
            'paid_amount' => (int) $this->paid_amount,
            'balance_due' => (int) $this->balance_due,
            'notes' => $this->notes,
            'terms_conditions' => $this->terms_conditions,
            'is_stock_deducted' => (bool) $this->is_stock_deducted,
            'is_accounting_posted' => (bool) $this->is_accounting_posted,
            'can_edit' => $this->document_status === 'draft',
            'can_delete' => $this->document_status === 'draft',
            'can_post' => $this->document_status === 'draft',
            'can_cancel' => $this->document_status === 'posted' && $this->cancelled_at === null,
            'items' => SalesDocumentItemResource::collection($this->whenLoaded('items')),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'code' => $this->customer->code,
            ] : null),
            'sales_document_type' => $this->whenLoaded('salesDocumentType', fn () => $this->salesDocumentType ? [
                'id' => $this->salesDocumentType->id,
                'name' => $this->salesDocumentType->name,
                'code' => $this->salesDocumentType->code,
                'alias' => $this->salesDocumentType->alias,
            ] : null),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
                'code' => $this->branch->code,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
