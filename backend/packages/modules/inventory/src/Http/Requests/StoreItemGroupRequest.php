<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemGroupRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique(ItemGroup::class, 'name')],
            'alias' => ['nullable', 'string', 'max:255', Rule::unique(ItemGroup::class, 'alias')],
            'print_name' => 'nullable|string|max:255',
            'code' => ['nullable', 'string', 'max:255', Rule::unique(ItemGroup::class, 'code')],
            'description' => 'nullable|string',
            'parent_id' => ['nullable', Rule::exists(ItemGroup::class, 'id')],
            'tax_category_id' => ['nullable', Rule::exists(TaxCategory::class, 'id')],
            'is_primary' => 'boolean',
            'is_default' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'display_order' => 'nullable|integer',
            'metadata' => 'nullable|array',
        ];
    }
}
