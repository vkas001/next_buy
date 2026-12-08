<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'rate_local' => $this->rate_local,
            'rate_imp_exp' => $this->rate_imp_exp,
            'zero_tax_type' => $this->zero_tax_type,
            'tax_on_mrp' => $this->tax_on_mrp,
            'mrp_tax_rate' => $this->mrp_tax_rate,
            'tax_on_mrp_type' => $this->tax_on_mrp_type,
            'service_tax_rate' => $this->service_tax_rate,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
