<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemUnitRequest extends FormRequest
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
            'item_id' => ['sometimes', 'required', Rule::exists(Item::class, 'id')],
            'name' => 'sometimes|required|string|max:255',
            'short_name' => 'sometimes|nullable|string|max:50',
            'conversion_factor' => 'sometimes|nullable|numeric|gt:0',
            'is_main' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'category' => 'sometimes|nullable|in:count,weight,volume,length,area,time',
        ];
    }
}
