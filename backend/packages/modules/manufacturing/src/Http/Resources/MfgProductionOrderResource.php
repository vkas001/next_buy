<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MfgProductionOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_no' => $this->order_no,
            'bom_id' => $this->bom_id,
            'quantity_planned' => $this->quantity_planned,
            'quantity_produced' => $this->quantity_produced,
            'status' => $this->status,
            'planned_start' => $this->planned_start,
            'planned_end' => $this->planned_end,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'notes' => $this->notes,
            'bom' => new MfgBomResource($this->whenLoaded('bom')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
