<?php

namespace Ibiz\Modules\Masters\Http\Requests;

use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpsertCurrencySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Model-based rules so they resolve on the company connection.
            'base_currency_id' => ['required', Rule::exists(Currency::class, 'id')],
            'display_currency_id' => ['nullable', Rule::exists(Currency::class, 'id')],
            'allow_multi_currency' => 'boolean',
            'currency_format_type' => 'nullable|in:south_asian,international',
            'decimal_places' => 'nullable|integer|min:0|max:4',
            // Operational money precision (R58/R59). The factor is explicit and
            // user-configurable — never inferred from the currency code — and may
            // be any valid positive integer (100, 1000, 10000, …).
            'calculation_factor' => 'nullable|integer|min:1|max:1000000',
            'calculation_scale' => 'nullable|integer|min:0|max:6',
            'display_scale' => 'nullable|integer|min:0|max:6',
            'posting_scale' => 'nullable|integer|min:0|max:6',
            'thousand_separator' => 'nullable|string|max:5',
            'decimal_separator' => 'nullable|string|max:5',
            'show_symbol' => 'boolean',
            'symbol_position' => 'nullable|in:before,after',
            'show_symbol_space' => 'boolean',
            'show_code' => 'boolean',
            'rounding_method' => 'nullable|in:half_up,half_down,up,down',
            'rounding_precision' => 'nullable|integer|min:0|max:4',
            'amount_in_words_language' => 'nullable|in:ne,en',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Reject invalid precision combinations: the settled (posting) and rendered
     * (display) precision can never exceed the arithmetic (calculation) precision
     * — otherwise the authoritative posted figure could not be represented.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $calculation = (int) $this->input('calculation_scale', 2);

                foreach (['display_scale', 'posting_scale'] as $field) {
                    if ((int) $this->input($field, 2) > $calculation) {
                        $validator->errors()->add(
                            $field,
                            "The {$field} may not exceed the calculation scale ({$calculation})."
                        );
                    }
                }
            },
        ];
    }
}
