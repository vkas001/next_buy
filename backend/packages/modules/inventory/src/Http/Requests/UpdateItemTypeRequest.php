<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemTypeRequest extends FormRequest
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
        $typeId = $this->route('item_type');

        return [
            'name' => 'sometimes|required|string|max:255',
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(ItemType::class, 'slug')->ignore($typeId)],
            'code' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique(ItemType::class, 'code')->ignore($typeId)],
            'description' => 'sometimes|nullable|string',
            'has_variants' => 'sometimes|boolean',
            'has_attributes' => 'sometimes|boolean',
            'track_inventory' => 'sometimes|boolean',
            'has_serial_numbers' => 'sometimes|boolean',
            'has_expiry' => 'sometimes|boolean',
            'has_batches' => 'sometimes|boolean',
            'is_physical' => 'sometimes|boolean',
            'pricing_type' => 'sometimes|nullable|in:simple,tiered,dynamic',
            'icon' => 'sometimes|nullable|string|max:255',
            'color' => 'sometimes|nullable|string|max:20',
            'default_view' => 'sometimes|nullable|string|max:255',
            'requires_approval' => 'sometimes|boolean',
            'requires_quality_check' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|nullable|integer',
        ];
    }
}
