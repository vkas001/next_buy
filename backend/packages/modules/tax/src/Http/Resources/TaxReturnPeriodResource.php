<?php

declare(strict_types=1);

namespace Ibiz\Modules\Tax\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxReturnPeriodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fiscal_year_id' => $this->fiscal_year_id,
            'period_name' => $this->period_name,
            'period_type' => $this->period_type,
            'start_date_en' => $this->start_date_en?->toDateString(),
            'start_date_np' => $this->start_date_np,
            'end_date_en' => $this->end_date_en?->toDateString(),
            'end_date_np' => $this->end_date_np,
            'return_type' => $this->return_type,
            'status' => $this->status,
            'filed_at' => $this->filed_at,
            'filed_by' => $this->filed_by,
            'locked_at' => $this->locked_at,
            'locked_by' => $this->locked_by,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
