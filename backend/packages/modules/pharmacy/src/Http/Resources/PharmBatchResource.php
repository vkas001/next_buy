<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PharmBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'drug_id' => $this->drug_id,
            'batch_no' => $this->batch_no,
            'expiry_date' => $this->expiry_date?->toDateString(),
            'days_to_expiry' => $this->expiry_date !== null
                ? (int) now()->startOfDay()->diffInDays($this->expiry_date->startOfDay(), false)
                : null,
            'quantity_received' => $this->quantity_received,
            'quantity_on_hand' => $this->quantity_on_hand,
            'cost_minor' => $this->cost_minor,
            'mrp_minor' => $this->mrp_minor,
            'status' => $this->status,
            'drug' => $this->whenLoaded('drug', fn () => $this->drug ? [
                'id' => $this->drug->id,
                'name' => $this->drug->name,
                'code' => $this->drug->code,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
