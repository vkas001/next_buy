<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockTransferItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'stock_transfer_id' => $this->stock_transfer_id,
            'line_no' => $this->line_no,
            'item_id' => $this->item_id,
            'item_unit_id' => $this->item_unit_id,
            'batch_id' => $this->batch_id,
            'stock_transaction_id' => $this->stock_transaction_id,
            'stock_transaction_in_id' => $this->stock_transaction_in_id,
            'quantity' => $this->quantity,
            'rate' => $this->rate,
            'amount' => $this->amount,
            'remarks' => $this->remarks,
            'item' => $this->whenLoaded('item'),
            'item_unit' => $this->whenLoaded('itemUnit'),
            'stock_transaction' => $this->whenLoaded('stockTransaction'),
            'stock_transaction_in' => $this->whenLoaded('stockTransactionIn'),
        ];
    }
}
