<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MfgBomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_item_id' => $this->product_item_id,
            'name' => $this->name,
            'code' => $this->code,
            'output_quantity' => $this->output_quantity,
            'is_active' => $this->is_active,
            'lines' => MfgBomLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
