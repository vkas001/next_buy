<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseOrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ordered = (float) $this->quantity_ordered;
        $received = (float) $this->quantity_received;

        return [
            'id' => $this->id,
            'purchase_order_id' => $this->purchase_order_id,
            'item_id' => $this->item_id,
            'item_unit_id' => $this->item_unit_id,
            'quantity_ordered' => $ordered,
            'quantity_received' => $received,
            'remaining' => max(0, $ordered - $received),
            // Alias consumed by the GRN "load from order" editor.
            'quantity_receivable' => max(0, $ordered - $received),
            // Money is integer minor units (paisa).
            'unit_cost' => (int) $this->unit_cost,
            'subtotal' => (int) $this->subtotal,
            'tax_amount' => (int) $this->tax_amount,
            'discount_amount' => (int) $this->discount_amount,
            'total_amount' => (int) $this->total_amount,
            'notes' => $this->notes,
            'item' => $this->whenLoaded('item', fn () => $this->item ? [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'code' => $this->item->code,
            ] : null),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => $this->itemUnit ? [
                'id' => $this->itemUnit->id,
                'name' => $this->itemUnit->name,
                'short_name' => $this->itemUnit->short_name,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
