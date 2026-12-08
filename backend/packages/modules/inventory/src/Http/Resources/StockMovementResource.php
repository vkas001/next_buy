<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
{
    /**
     * Transform the stock transaction into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transaction_number' => $this->transaction_number,
            'stock_transaction_type_id' => $this->stock_transaction_type_id,
            'stock_master_id' => $this->stock_master_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'stock_batch_id' => $this->stock_batch_id,
            'quantity' => $this->quantity,
            'quantity_in' => $this->quantity_in,
            'quantity_out' => $this->quantity_out,
            'unit_cost' => $this->unit_cost,
            'total_cost' => $this->total_cost,
            // Standard-costing variance (null for other costing methods).
            'standard_unit_cost' => $this->meta_data['standard_unit_cost'] ?? null,
            'cost_variance' => $this->meta_data['cost_variance'] ?? null,
            'cost_variance_total' => $this->meta_data['cost_variance_total'] ?? null,
            'balance_quantity' => $this->balance_quantity,
            'movement_type' => $this->movement_type,
            'status' => $this->status,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'reference_number' => $this->reference_number,
            'narration' => $this->narration,
            'transaction_date' => $this->transaction_date,
            'created_by' => $this->created_by,
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item?->id,
                'name' => $this->item?->name,
                'code' => $this->item?->code,
            ]),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => [
                'id' => $this->itemUnit?->id,
                'name' => $this->itemUnit?->name,
            ]),
            'stock_transaction_type' => $this->whenLoaded('stockTransactionType', fn () => [
                'id' => $this->stockTransactionType?->id,
                'code' => $this->stockTransactionType?->code,
                'name' => $this->stockTransactionType?->name,
            ]),
            'stock_batch' => $this->whenLoaded('stockBatch', fn () => [
                'id' => $this->stockBatch?->id,
                'batch_number' => $this->stockBatch?->batch_number,
            ]),
        ];
    }
}
