<?php

namespace Ibiz\Modules\Masters\Http\Requests;

use Ibiz\Modules\Masters\Models\NumberingType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentNumberSequenceRequest extends FormRequest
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
            // Model-based rule: the catalog lives in the company database, and a
            // raw table rule would resolve on the default (tenant) connection.
            'numbering_type_key' => ['required', 'string', Rule::exists(NumberingType::class, 'key')],
            'branch_id' => 'nullable|integer',
            'terminal_id' => 'nullable|integer',
            'fiscal_year_id' => 'nullable|integer',
            'series' => 'nullable|string|max:50',
            'prefix' => 'nullable|string|max:50',
            'suffix' => 'nullable|string|max:50',
            'sequence_format' => 'nullable|string|max:255',
            'next_number' => 'nullable|integer|min:1',
            'padding' => 'nullable|integer|min:1|max:10',
            'reset_period' => 'nullable|in:never,fiscal_year,year,month',
            'is_locked' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
