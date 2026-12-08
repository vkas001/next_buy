<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemPriceResource extends JsonResource
{
    /**
     * Transform the item price into an array.
     *
     * Amounts are returned as integer minor units (paisa) — money is never
     * floated (R58–R60).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'price_tier_id' => $this->price_tier_id,
            'price_list_id' => $this->price_list_id,
            'purchase_price' => $this->purchase_price,
            'sale_price' => $this->sale_price,
            'mrp' => $this->mrp,
            'min_sale_price' => $this->min_sale_price,
            'max_discount_percent' => $this->max_discount_percent,
            'max_discount_amount' => $this->max_discount_amount,
            'min_quantity' => $this->min_quantity,
            'max_quantity' => $this->max_quantity,
            'is_tax_inclusive' => $this->is_tax_inclusive,
            'tax_category_id' => $this->tax_category_id,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'code' => $this->item->code,
            ]),
            'price_tier' => $this->whenLoaded('priceTier', fn () => [
                'id' => $this->priceTier->id,
                'name' => $this->priceTier->name,
                'code' => $this->priceTier->code,
                'priority' => $this->priceTier->priority,
            ]),
            'price_list' => $this->whenLoaded('priceList', fn () => [
                'id' => $this->priceList->id,
                'name' => $this->priceList->name,
                'code' => $this->priceList->code,
            ]),
            'tax_category' => $this->whenLoaded('taxCategory', fn () => [
                'id' => $this->taxCategory->id,
                'name' => $this->taxCategory->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
