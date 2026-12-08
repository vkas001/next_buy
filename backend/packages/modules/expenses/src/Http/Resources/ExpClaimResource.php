<?php

declare(strict_types=1);

namespace Ibiz\Modules\Expenses\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpClaimResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_no' => $this->claim_no,
            'employee_id' => $this->employee_id,
            'category' => $this->category,
            'notes' => $this->notes,
            'receipts' => $this->receipts,
            'amount_minor' => (int) $this->amount_minor,
            'status' => $this->status,
            'approved_by' => $this->approved_by,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'approved_at' => $this->approved_at?->toISOString(),
            'rejected_at' => $this->rejected_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'voucher_id' => $this->voucher_id,
            'payout_voucher_id' => $this->payout_voucher_id,
            'lines' => ExpClaimLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
