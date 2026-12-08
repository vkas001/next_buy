<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LogShipmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shipment_no' => $this->shipment_no,
            'shipper_party_profile_id' => $this->shipper_party_profile_id,
            'carrier_id' => $this->carrier_id,
            'consignee_name' => $this->consignee_name,
            'origin' => $this->origin,
            'destination' => $this->destination,
            'status' => $this->status,
            'dispatched_at' => $this->dispatched_at?->toISOString(),
            'delivered_at' => $this->delivered_at?->toISOString(),
            'freight_minor' => $this->freight_minor,
            'notes' => $this->notes,
            'carrier' => $this->whenLoaded('carrier', fn () => $this->carrier ? [
                'id' => $this->carrier->id,
                'name' => $this->carrier->name,
                'code' => $this->carrier->code,
            ] : null),
            'events' => $this->whenLoaded('events', fn () => LogShipmentEventResource::collection($this->events)->resolve()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
