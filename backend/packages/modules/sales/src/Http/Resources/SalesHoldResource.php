<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesHoldResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = is_array($this->payload) ? $this->payload : [];

        return [
            'id' => (int) $this->id,
            'hold_number' => $this->hold_number,
            'status' => $this->status,
            'fiscal_year_id' => $this->fiscal_year_id === null ? null : (int) $this->fiscal_year_id,
            'branch_id' => $this->branch_id === null ? null : (int) $this->branch_id,
            'customer_id' => $this->customer_id,
            'sales_document_type_id' => $this->sales_document_type_id === null ? null : (int) $this->sales_document_type_id,
            // Money is integer minor units (skill R58).
            'deposit_minor' => (int) $this->deposit_minor,
            'pickup_on' => $this->pickup_on?->toDateString(),
            'sales_document_id' => $this->sales_document_id === null ? null : (int) $this->sales_document_id,
            'notes' => $this->notes,
            'attributes' => $payload['attributes'] ?? [],
            'items' => $payload['items'] ?? [],
            'can_resume' => $this->status === 'held',
            'can_convert' => in_array($this->status, ['held', 'resumed'], true),
            'can_cancel' => in_array($this->status, ['held', 'resumed'], true),
            'created_by_user_id' => (int) $this->created_by_user_id,
            'converted_at' => $this->converted_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
