<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Requests;

use Ibiz\Modules\Manufacturing\Models\MfgBom;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMfgProductionOrderRequest extends FormRequest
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
            'bom_id' => ['required', 'integer', Rule::exists(MfgBom::class, 'id')],
            'quantity_planned' => ['required', 'numeric', 'gt:0'],
            'planned_start' => ['nullable', 'date'],
            'planned_end' => ['nullable', 'date', 'after_or_equal:planned_start'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
