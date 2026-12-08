<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierPaymentAllocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_payment_id' => $this->supplier_payment_id,
            'purchase_bill_id' => $this->purchase_bill_id,
            // Money is integer minor units (paisa).
            'amount' => (int) $this->amount,
            'purchase_bill' => $this->whenLoaded('purchaseBill', fn () => $this->purchaseBill ? [
                'id' => $this->purchaseBill->id,
                'bill_no' => $this->purchaseBill->bill_no,
                'bill_date' => $this->purchaseBill->bill_date?->toDateString(),
                'status' => $this->purchaseBill->status,
                'grand_total' => (int) $this->purchaseBill->grand_total,
                'paid_amount' => (int) $this->purchaseBill->paid_amount,
                'balance_amount' => (int) $this->purchaseBill->balance_amount,
            ] : null),
        ];
    }
}
