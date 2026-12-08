<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOpeningStockRequest extends FormRequest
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
            'branch_id' => ['nullable', 'integer'],
            'item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'item_variant_id' => ['nullable', 'integer', Rule::exists(ItemVariant::class, 'id')],
            'item_unit_id' => ['required', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'batch_number' => ['nullable', 'string', 'max:255'],
            'expiry_date' => ['nullable', 'date'],
            'manufacturing_date' => ['nullable', 'date'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'integer', 'min:0'],
            'fiscal_year_id' => ['nullable', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'recorded_at' => ['nullable', 'date'],
            'recorded_by' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
