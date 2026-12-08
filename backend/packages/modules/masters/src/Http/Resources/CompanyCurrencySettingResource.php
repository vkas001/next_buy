<?php

namespace Ibiz\Modules\Masters\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyCurrencySettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'base_currency_id' => $this->base_currency_id,
            'display_currency_id' => $this->display_currency_id,
            'base_currency' => new CurrencyResource($this->baseCurrency),
            'display_currency' => new CurrencyResource($this->displayCurrency),
            'allow_multi_currency' => $this->allow_multi_currency,
            'currency_format_type' => $this->currency_format_type,
            'decimal_places' => $this->decimal_places,
            'calculation_factor' => $this->calculation_factor,
            'calculation_scale' => $this->calculation_scale,
            'display_scale' => $this->display_scale,
            'posting_scale' => $this->posting_scale,
            'thousand_separator' => $this->thousand_separator,
            'decimal_separator' => $this->decimal_separator,
            'show_symbol' => $this->show_symbol,
            'symbol_position' => $this->symbol_position,
            'show_symbol_space' => $this->show_symbol_space,
            'show_code' => $this->show_code,
            'rounding_method' => $this->rounding_method,
            'rounding_precision' => $this->rounding_precision,
            'amount_in_words_language' => $this->amount_in_words_language,
            'is_active' => $this->is_active,
        ];
    }
}
