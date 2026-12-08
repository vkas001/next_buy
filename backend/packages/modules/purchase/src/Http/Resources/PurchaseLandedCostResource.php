<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseLandedCostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'good_receipt_note_id' => (int) $this->good_receipt_note_id,
            'name' => $this->name,
            'code' => $this->code,
            'amount' => (int) $this->amount,
            'allocation_basis' => $this->allocation_basis,
            'company_account_id' => $this->company_account_id === null ? null : (int) $this->company_account_id,
            'supplier_account_id' => $this->supplier_account_id === null ? null : (int) $this->supplier_account_id,
            'status' => $this->status,
            'posted_at' => $this->posted_at?->toISOString(),
            'notes' => $this->notes,
            'allocations' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($allocation): array => [
                'good_receipt_item_id' => (int) $allocation->good_receipt_item_id,
                'item_id' => (int) $allocation->item_id,
                'basis_amount' => (int) $allocation->basis_amount,
                'allocated_amount' => (int) $allocation->allocated_amount,
            ])->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
