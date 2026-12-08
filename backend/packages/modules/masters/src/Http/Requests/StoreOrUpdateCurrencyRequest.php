<?php

namespace Ibiz\Modules\Masters\Http\Requests;

use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrUpdateCurrencyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Model-based rule: `currencies` is a company-tier table, so the rule
            // must resolve on the model's (company) connection — the string form
            // `unique:currencies,...` queries the default (tenant) connection.
            'code' => [
                'required', 'string', 'max:10',
                Rule::unique(Currency::class, 'code')->ignore($this->route('currency')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:20'],
            'subunit_name' => ['nullable', 'string', 'max:255'],
            'subunit_symbol' => ['nullable', 'string', 'max:20'],
            'subunit_to_unit' => ['nullable', 'integer', 'min:1'], // set default as 0
            'decimal_places' => ['nullable', 'integer', 'min:0', 'max:10'],
            'format' => ['nullable', 'string', 'max:255'],
            'locale' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
