<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OpeningStockResource extends JsonResource
{
    /**
     * Transform the opening stock entry into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'batch_number' => $this->batch_number,
            'expiry_date' => $this->expiry_date,
            'manufacturing_date' => $this->manufacturing_date,
            'quantity' => $this->quantity,
            'unit_cost' => $this->unit_cost,
            'total_value' => $this->total_value,
            'fiscal_year_id' => $this->fiscal_year_id,
            'is_locked' => $this->is_locked,
            'recorded_at' => $this->recorded_at,
            'recorded_by' => $this->recorded_by,
            'notes' => $this->notes,
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item?->id,
                'name' => $this->item?->name,
                'code' => $this->item?->code,
            ]),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => [
                'id' => $this->itemUnit?->id,
                'name' => $this->itemUnit?->name,
            ]),
            'fiscal_year' => $this->whenLoaded('fiscalYear', fn () => [
                'id' => $this->fiscalYear?->id,
                'name' => $this->fiscalYear?->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
