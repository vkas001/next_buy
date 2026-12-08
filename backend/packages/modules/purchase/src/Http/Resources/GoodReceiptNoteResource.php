<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodReceiptNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'grn_number' => $this->grn_number,
            'purchase_order_id' => $this->purchase_order_id,
            'supplier_id' => $this->supplier_account_id,
            'supplier_account_id' => $this->supplier_account_id,
            'received_by_user_id' => $this->received_by_user_id,
            'receipt_date' => $this->receipt_date?->toDateString(),
            'supplier_invoice_number' => $this->supplier_invoice_number,
            'supplier_invoice_date' => $this->supplier_invoice_date?->toDateString(),
            'status' => $this->status,
            'notes' => $this->notes,
            'purchase_order' => $this->whenLoaded('purchaseOrder', fn () => [
                'id' => $this->purchaseOrder?->id,
                'po_number' => $this->purchaseOrder?->po_number,
                'status' => $this->purchaseOrder?->status,
            ]),
            'items' => GoodReceiptItemResource::collection($this->whenLoaded('items')),
            'landed_costs' => PurchaseLandedCostResource::collection($this->whenLoaded('landedCosts')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
