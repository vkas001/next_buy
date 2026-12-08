<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Requests;

use Ibiz\Modules\Manufacturing\Models\MfgBom;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMfgBomRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(MfgBom::class, 'code')],
            // Soft reference to inventory.items (no cross-module FK).
            'product_item_id' => ['nullable', 'integer'],
            'output_quantity' => ['nullable', 'numeric', 'gt:0'],
            'is_active' => ['boolean'],
            'lines' => ['nullable', 'array'],
            'lines.*.component_item_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost_minor' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
