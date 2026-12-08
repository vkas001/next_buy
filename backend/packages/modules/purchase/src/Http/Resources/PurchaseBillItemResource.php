<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseBillItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'purchase_bill_id' => $this->purchase_bill_id,
            'purchase_order_id' => $this->purchase_order_id,
            'purchase_order_item_id' => $this->purchase_order_item_id,
            'good_receipt_note_id' => $this->good_receipt_note_id,
            'good_receipt_item_id' => $this->good_receipt_item_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'quantity' => $this->quantity,
            'rate' => $this->rate,
            'discount_amount' => $this->discount_amount,
            'tax_amount' => $this->tax_amount,
            'line_total' => $this->line_total,
            'item' => $this->whenLoaded('item', fn () => $this->summary($this->item)),
            'item_variant' => $this->whenLoaded('itemVariant', fn () => $this->summary($this->itemVariant)),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => $this->summary($this->itemUnit)),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function summary(mixed $model): ?array
    {
        if ($model === null) {
            return null;
        }

        return [
            'id' => (int) $model->getKey(),
            'name' => $model->name ?? null,
            'code' => $model->code ?? null,
        ];
    }
}
