<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CrossDockRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'inbound_location_id' => $this->inbound_location_id,
            'outbound_location_id' => $this->outbound_location_id,
            'quantity' => (float) $this->quantity,
            'inbound_reference_type' => $this->inbound_reference_type,
            'inbound_reference_id' => $this->inbound_reference_id,
            'outbound_reference_type' => $this->outbound_reference_type,
            'outbound_reference_id' => $this->outbound_reference_id,
            'status' => $this->status,
            'notes' => $this->notes,
            'completed_at' => $this->completed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
