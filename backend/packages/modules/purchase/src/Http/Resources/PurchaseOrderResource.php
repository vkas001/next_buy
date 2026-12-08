<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'po_number' => $this->po_number,
            'branch_id' => $this->branch_id,
            'purchase_type_id' => $this->purchase_type_id,
            'supplier_account_id' => $this->supplier_account_id,
            // The frontend contract calls the supplier account `supplier_id`.
            'supplier_id' => $this->supplier_account_id,
            'created_by_user_id' => $this->created_by_user_id,
            'order_date' => $this->order_date?->toDateString(),
            'expected_delivery_date' => $this->expected_delivery_date?->toDateString(),
            'delivery_date' => $this->delivery_date?->toDateString(),
            'status' => $this->status,
            'approval_status' => $this->approval_status ?? 'pending',
            'approved_by_user_id' => $this->approved_by_user_id === null ? null : (int) $this->approved_by_user_id,
            'approved_at' => $this->approved_at?->toISOString(),
            'approval_notes' => $this->approval_notes,
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            'notes' => $this->notes,
            'terms_conditions' => $this->terms_conditions,
            // Money is integer minor units (paisa).
            'subtotal' => (int) $this->subtotal,
            'tax_amount' => (int) $this->tax_amount,
            'discount_amount' => (int) $this->discount_amount,
            'shipping_cost' => (int) $this->shipping_cost,
            'total_amount' => (int) $this->total_amount,
            'is_submitted' => $this->status === 'submitted',
            'is_cancelled' => $this->status === 'cancelled',
            'is_fully_received' => $this->status === 'fully_received',
            'can_edit' => $this->status === 'draft',
            'can_submit' => $this->status === 'draft',
            'can_cancel' => in_array($this->status, ['draft', 'submitted'], true),
            'can_approve' => $this->status !== 'cancelled' && ($this->approval_status ?? 'pending') === 'pending',
            'items' => PurchaseOrderItemResource::collection($this->whenLoaded('items')),
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'code' => $this->supplier->code,
                'alias' => $this->supplier->alias,
                'print_name' => $this->supplier->print_name,
                'email' => $this->supplier->email,
                'phone_number' => $this->supplier->phone_number,
                'tax_number' => $this->supplier->tax_number,
                'tin_number' => $this->supplier->tin_number,
            ] : null),
            'purchase_type' => $this->whenLoaded('purchaseType', fn () => $this->purchaseType ? [
                'id' => $this->purchaseType->id,
                'name' => $this->purchaseType->name,
                'code' => $this->purchaseType->code,
                'purchase_nature' => $this->purchaseType->purchase_nature,
                'tax_mode' => $this->purchaseType->tax_mode,
            ] : null),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
                'code' => $this->branch->code,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
