<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Requests;

use Ibiz\Modules\Manufacturing\Models\MfgBom;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMfgBomRequest extends FormRequest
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
        $bomId = $this->route('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:60', Rule::unique(MfgBom::class, 'code')->ignore($bomId)],
            'product_item_id' => ['sometimes', 'nullable', 'integer'],
            'output_quantity' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],
            'lines' => ['sometimes', 'nullable', 'array'],
            'lines.*.component_item_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost_minor' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
