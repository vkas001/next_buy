<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemUnitRequest extends FormRequest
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
            'item_id' => ['required', Rule::exists(Item::class, 'id')],
            'name' => 'required|string|max:255',
            'short_name' => 'nullable|string|max:50',
            'conversion_factor' => 'nullable|numeric|gt:0',
            'is_main' => 'boolean',
            'is_active' => 'boolean',
            'category' => 'nullable|in:count,weight,volume,length,area,time',
        ];
    }
}
