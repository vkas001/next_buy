<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemGroupRequest extends FormRequest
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
        $groupId = $this->route('item_group');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(ItemGroup::class, 'name')->ignore($groupId)],
            'alias' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(ItemGroup::class, 'alias')->ignore($groupId)],
            'print_name' => 'sometimes|nullable|string|max:255',
            'code' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(ItemGroup::class, 'code')->ignore($groupId)],
            'description' => 'sometimes|nullable|string',
            'parent_id' => ['sometimes', 'nullable', Rule::exists(ItemGroup::class, 'id')],
            'tax_category_id' => ['sometimes', 'nullable', Rule::exists(TaxCategory::class, 'id')],
            'is_primary' => 'sometimes|boolean',
            'is_default' => 'sometimes|boolean',
            'is_system' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'display_order' => 'sometimes|nullable|integer',
            'metadata' => 'sometimes|nullable|array',
        ];
    }
}
