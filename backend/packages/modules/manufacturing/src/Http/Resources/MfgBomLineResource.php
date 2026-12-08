<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MfgBomLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bom_id' => $this->bom_id,
            'component_item_id' => $this->component_item_id,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_cost_minor' => $this->unit_cost_minor,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
