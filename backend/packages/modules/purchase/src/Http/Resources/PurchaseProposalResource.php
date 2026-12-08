<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id === null ? null : (int) $this->branch_id,
            'item_id' => (int) $this->item_id,
            'item_variant_id' => $this->item_variant_id === null ? null : (int) $this->item_variant_id,
            'supplier_account_id' => $this->supplier_account_id === null ? null : (int) $this->supplier_account_id,
            'supplier_id' => $this->supplier_account_id === null ? null : (int) $this->supplier_account_id,
            'available_quantity' => (float) $this->available_quantity,
            'reorder_level' => (float) $this->reorder_level,
            'target_quantity' => (float) $this->target_quantity,
            'suggested_quantity' => (float) $this->suggested_quantity,
            'status' => $this->status,
            'purchase_order_id' => $this->purchase_order_id === null ? null : (int) $this->purchase_order_id,
            'generated_at' => $this->generated_at?->toISOString(),
            'item' => $this->whenLoaded('item', fn () => $this->item ? [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'code' => $this->item->code,
                'reorder_level' => (int) $this->item->reorder_level,
            ] : null),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
                'code' => $this->branch->code,
            ] : null),
            'purchase_order' => $this->whenLoaded('purchaseOrder', fn () => $this->purchaseOrder ? [
                'id' => $this->purchaseOrder->id,
                'po_number' => $this->purchaseOrder->po_number,
                'status' => $this->purchaseOrder->status,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
