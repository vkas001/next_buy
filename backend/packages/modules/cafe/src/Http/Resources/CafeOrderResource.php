<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'table_id' => $this->table_id,
            'order_no' => $this->order_no,
            'type' => $this->type,
            'status' => $this->status,
            'total_minor' => (int) $this->total_minor,
            'tip_minor' => (int) $this->tip_minor,
            'sale_total_minor' => (int) $this->total_minor + (int) $this->tip_minor,
            'sales_document_id' => $this->sales_document_id,
            'lines' => CafeOrderLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
