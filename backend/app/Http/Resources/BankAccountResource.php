<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BankAccountResource extends JsonResource
{
    /**
     * Transform the bank account into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bankable_id' => $this->bankable_id,
            'bankable_type' => $this->bankable_type,
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'account_holder_name' => $this->account_holder_name,
            'bank_code' => $this->bank_code,
            'branch_name' => $this->branch_name,
            'swift_code' => $this->swift_code,
            'routing_number' => $this->routing_number,
            'account_type' => $this->account_type,
            'opening_balance' => $this->opening_balance,
            'opening_balance_date' => $this->opening_balance_date?->toISOString(),
            'description' => $this->description,
            'is_default' => (bool) $this->is_default,
            'is_active' => (bool) $this->is_active,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
