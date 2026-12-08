<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Resources;

use Ibiz\Modules\Integrations\Models\IntegrationIngestLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IntegrationIngestLog */
class IntegrationIngestLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'device_id' => $this->device_id,
            'definition_key' => $this->definition_key,
            'external_punch_id' => $this->external_punch_id,
            'employee_reference' => $this->employee_reference,
            'status' => $this->status?->value,
            'reason' => $this->reason,
            'received_at' => $this->received_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
