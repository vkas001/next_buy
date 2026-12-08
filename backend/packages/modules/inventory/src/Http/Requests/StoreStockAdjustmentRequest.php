<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'adjustment_date' => ['nullable', 'date'],
            'adjustment_type' => ['required', 'string', 'in:add,remove,write_off'],
            'reason' => ['nullable', 'string', 'in:physical_count,damaged,expired,lost,quality_issue,other'],
            'reason_description' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_variant_id' => ['nullable', 'integer'],
            'items.*.item_unit_id' => ['required', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.stock_batch_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'integer', 'min:0'],
            'items.*.reason' => ['nullable', 'string'],
        ];
    }
}
