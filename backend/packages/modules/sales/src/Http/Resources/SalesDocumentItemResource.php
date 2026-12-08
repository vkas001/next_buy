<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesDocumentItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_no' => $this->line_no === null ? null : (int) $this->line_no,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'stock_batch_id' => $this->stock_batch_id,
            'description' => $this->description,
            'quantity' => (float) $this->quantity,
            // Money is integer minor units (paisa).
            'unit_price' => (int) $this->unit_price,
            'unit_cost' => (int) ($this->unit_cost ?? 0),
            'subtotal' => (int) $this->subtotal,
            'discount_type' => $this->discount_type,
            'discount_percent' => (float) $this->discount_percent,
            'discount_amount' => (int) $this->discount_amount,
            'tax_id' => $this->tax_id,
            'tax_percent' => (float) $this->tax_percent,
            'tax_amount' => (int) $this->tax_amount,
            'cess_percent' => (float) $this->cess_percent,
            'cess_amount' => (int) $this->cess_amount,
            'net_amount' => (int) $this->net_amount,
            'total_amount' => (int) $this->total_amount,
            'quantity_returned' => (float) $this->quantity_returned,
            'status' => $this->status,
            'notes' => $this->notes,
            'item' => $this->whenLoaded('item', fn () => $this->item ? [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'code' => $this->item->code,
            ] : null),
            'unit' => $this->whenLoaded('unit', fn () => $this->unit ? [
                'id' => $this->unit->id,
                'name' => $this->unit->name,
                'code' => $this->unit->short_name,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
