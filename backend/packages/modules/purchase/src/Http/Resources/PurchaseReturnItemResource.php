<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseReturnItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'purchase_return_id' => $this->purchase_return_id,
            'purchase_bill_item_id' => $this->purchase_bill_item_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'warehouse_id' => $this->warehouse_id,
            'line_no' => $this->line_no,
            'quantity' => (float) $this->quantity,
            // Money is integer minor units (paisa).
            'rate' => (int) $this->rate,
            'discount_amount' => (int) $this->discount_amount,
            'taxable_amount' => (int) $this->taxable_amount,
            'tax_rate' => (float) $this->tax_rate,
            'tax_amount' => (int) $this->tax_amount,
            'line_total' => (int) $this->line_total,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'item' => $this->whenLoaded('item', fn () => $this->item ? [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'code' => $this->item->code,
            ] : null),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => $this->itemUnit ? [
                'id' => $this->itemUnit->id,
                'name' => $this->itemUnit->name,
            ] : null),
        ];
    }
}
