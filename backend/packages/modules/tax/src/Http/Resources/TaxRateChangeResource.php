<?php

declare(strict_types=1);

namespace Ibiz\Modules\Tax\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxRateChangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tax_category_id' => $this->tax_category_id,
            'effective_date' => $this->effective_date?->toDateString(),
            'effective_from' => $this->effective_from,
            'rate_local' => $this->rate_local,
            'rate_imp_exp' => $this->rate_imp_exp,
            'rate_local_surcharge' => $this->rate_local_surcharge,
            'rate_imp_exp_surcharge' => $this->rate_imp_exp_surcharge,
            'zero_tax_type' => $this->zero_tax_type,
            'tax_on_mrp' => $this->tax_on_mrp,
            'mrp_tax_rate' => $this->mrp_tax_rate,
            'tax_on_mrp_type' => $this->tax_on_mrp_type,
            'entry_tax_rate' => $this->entry_tax_rate,
            'service_tax_rate' => $this->service_tax_rate,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
