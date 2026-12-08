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

class StoreItemRequest extends FormRequest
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
            'item_group_id' => ['nullable', Rule::exists(ItemGroup::class, 'id')],
            'brand_id' => ['nullable', Rule::exists(Brand::class, 'id')],
            'name' => ['required', 'string', 'max:255', Rule::unique(Item::class, 'name')],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique(Item::class, 'slug')],
            'code' => ['nullable', 'string', 'max:255', Rule::unique(Item::class, 'code')],
            'description' => 'nullable|string',
            'alias' => ['nullable', 'string', 'max:255', Rule::unique(Item::class, 'alias')],
            'print_name' => ['nullable', 'string', 'max:255', Rule::unique(Item::class, 'print_name')],
            'item_type_id' => ['required', Rule::exists(ItemType::class, 'id')],
            'sku_prefix' => 'nullable|string|max:255',
            'tax_category_id' => ['nullable', Rule::exists(TaxCategory::class, 'id')],
            'hsn_code' => 'nullable|string|max:255',
            'standard_cost' => 'nullable|integer|min:0',
            'reorder_level' => 'nullable|integer',
            'track_inventory' => 'boolean',
            'is_self_manufactured' => 'boolean',
            'is_active' => 'boolean',
            'metadata' => 'nullable|array',
        ];
    }
}
