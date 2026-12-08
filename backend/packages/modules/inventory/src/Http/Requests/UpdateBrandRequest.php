<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Brand;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBrandRequest extends FormRequest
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
        $brandId = $this->route('brand');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(Brand::class, 'name')->ignore($brandId)],
            'code' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique(Brand::class, 'code')->ignore($brandId)],
            'description' => 'sometimes|nullable|string',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
