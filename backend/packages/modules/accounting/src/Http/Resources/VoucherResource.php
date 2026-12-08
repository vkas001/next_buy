<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoucherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'voucher_type_id' => $this->voucher_type_id,
            'fiscal_year_id' => $this->fiscal_year_id,
            'number' => $this->number,
            'reference' => $this->reference,
            'date' => $this->date?->toDateString(),
            'narration' => $this->narration,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'tax_return_period_id' => $this->tax_return_period_id,
            'is_locked' => (bool) $this->is_locked,
            // Money-precision snapshot (R58/R59): frozen when the voucher was
            // posted so a later currency-setting change never reinterprets it.
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
