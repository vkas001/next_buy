<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Brand;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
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
        $itemId = $this->route('item');

        return [
            'item_group_id' => ['sometimes', 'nullable', Rule::exists(ItemGroup::class, 'id')],
            'brand_id' => ['sometimes', 'nullable', Rule::exists(Brand::class, 'id')],
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(Item::class, 'name')->ignore($itemId)],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(Item::class, 'slug')->ignore($itemId)],
            'code' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(Item::class, 'code')->ignore($itemId)],
            'description' => 'sometimes|nullable|string',
            'alias' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(Item::class, 'alias')->ignore($itemId)],
            'print_name' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(Item::class, 'print_name')->ignore($itemId)],
            'item_type_id' => ['sometimes', 'required', Rule::exists(ItemType::class, 'id')],
            'sku_prefix' => 'sometimes|nullable|string|max:255',
            'tax_category_id' => ['sometimes', 'nullable', Rule::exists(TaxCategory::class, 'id')],
            'hsn_code' => 'sometimes|nullable|string|max:255',
            'standard_cost' => 'sometimes|nullable|integer|min:0',
            'reorder_level' => 'sometimes|nullable|integer',
            'track_inventory' => 'sometimes|boolean',
            'is_self_manufactured' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'metadata' => 'sometimes|nullable|array',
        ];
    }
}
