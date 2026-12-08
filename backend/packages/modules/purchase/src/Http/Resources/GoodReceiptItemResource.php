<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodReceiptItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'good_receipt_note_id' => $this->good_receipt_note_id,
            'purchase_order_item_id' => $this->purchase_order_item_id,
            'item_id' => $this->item_id,
            'item_unit_id' => $this->item_unit_id,
            'stock_batch_id' => $this->stock_batch_id,
            'quantity_received' => $this->quantity_received,
            'quantity_accepted' => $this->quantity_accepted,
            'quantity_rejected' => $this->quantity_rejected,
            'rejection_reason' => $this->rejection_reason,
            'unit_cost' => $this->unit_cost,
            'subtotal' => $this->subtotal,
            'landed_cost_amount' => (int) ($this->landed_cost_amount ?? 0),
            'batch_number' => $this->batch_number,
            'manufacturing_date' => $this->manufacturing_date?->toDateString(),
            'expiry_date' => $this->expiry_date?->toDateString(),
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item?->id,
                'name' => $this->item?->name,
                'code' => $this->item?->code,
            ]),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => [
                'id' => $this->itemUnit?->id,
                'name' => $this->itemUnit?->name,
            ]),
            'stock_batch' => $this->whenLoaded('stockBatch', fn () => [
                'id' => $this->stockBatch?->id,
                'batch_number' => $this->stockBatch?->batch_number,
            ]),
        ];
    }
}
