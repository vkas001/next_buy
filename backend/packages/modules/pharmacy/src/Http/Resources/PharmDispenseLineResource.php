<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PharmDispenseLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dispense_id' => $this->dispense_id,
            'drug_id' => $this->drug_id,
            'batch_id' => $this->batch_id,
            'quantity' => $this->quantity,
            'unit_price_minor' => $this->unit_price_minor,
            'amount_minor' => $this->amount_minor,
            'drug' => $this->whenLoaded('drug', fn () => $this->drug ? [
                'id' => $this->drug->id,
                'name' => $this->drug->name,
                'code' => $this->drug->code,
            ] : null),
        ];
    }
}
