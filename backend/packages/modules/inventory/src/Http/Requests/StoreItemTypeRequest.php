<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemTypeRequest extends FormRequest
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
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', Rule::unique(ItemType::class, 'slug')],
            'code' => ['nullable', 'string', 'max:50', Rule::unique(ItemType::class, 'code')],
            'description' => 'nullable|string',
            'has_variants' => 'boolean',
            'has_attributes' => 'boolean',
            'track_inventory' => 'boolean',
            'has_serial_numbers' => 'boolean',
            'has_expiry' => 'boolean',
            'has_batches' => 'boolean',
            'is_physical' => 'boolean',
            'pricing_type' => 'nullable|in:simple,tiered,dynamic',
            'icon' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:20',
            'default_view' => 'nullable|string|max:255',
            'requires_approval' => 'boolean',
            'requires_quality_check' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ];
    }
}
