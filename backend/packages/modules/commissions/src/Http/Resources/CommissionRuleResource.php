<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommissionRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'employee_id' => $this->employee_id !== null ? (int) $this->employee_id : null,
            'role_id' => $this->role_id !== null ? (int) $this->role_id : null,
            'item_group_id' => $this->item_group_id !== null ? (int) $this->item_group_id : null,
            'commission_type' => $this->commission_type,
            'rate_bps' => (int) $this->rate_bps,
            'flat_minor' => (int) $this->flat_minor,
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
            'priority' => (int) $this->priority,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
