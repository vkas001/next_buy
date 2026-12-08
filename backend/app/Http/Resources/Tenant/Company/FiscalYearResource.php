<?php

namespace App\Http\Resources\Tenant\Company;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FiscalYearResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'rank' => $this->rank,
            'name' => $this->name,
            'code' => $this->code,
            'company_id' => $this->company_id,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'is_current' => (bool) $this->is_current,
            'allow_entry' => (bool) $this->allow_entry,
            'is_active' => (bool) $this->is_active,
            'is_closed' => (bool) $this->is_closed,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'company' => $this->whenLoaded('company'),
        ];
    }
}
