<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommissionEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sales_document_id' => (int) $this->sales_document_id,
            'employee_id' => (int) $this->employee_id,
            'commission_rule_id' => $this->commission_rule_id !== null ? (int) $this->commission_rule_id : null,
            'commission_type' => $this->commission_type,
            'rate_bps' => (int) $this->rate_bps,
            'flat_minor' => (int) $this->flat_minor,
            'base_amount_minor' => (int) $this->base_amount_minor,
            'commission_minor' => (int) $this->commission_minor,
            'document_date' => $this->document_date?->toDateString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
