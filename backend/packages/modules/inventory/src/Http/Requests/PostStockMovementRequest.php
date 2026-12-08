<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Requests;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PostStockMovementRequest extends FormRequest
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
            'item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'branch_id' => ['nullable', 'integer'],
            'item_variant_id' => ['nullable', 'integer', Rule::exists(ItemVariant::class, 'id')],
            'item_unit_id' => ['nullable', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'stock_transaction_type_id' => ['nullable', 'integer', Rule::exists(StockTransactionType::class, 'id')],
            'type_code' => ['nullable', 'string', Rule::in(array_keys(StockMovementService::CODE_TO_MOVEMENT))],
            'quantity' => ['required', 'numeric', 'not_in:0'],
            'unit_cost' => ['nullable', 'integer', 'min:0'],
            'stock_batch_id' => ['nullable', 'integer'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'supplier_batch_number' => ['nullable', 'string', 'max:100'],
            'manufacturing_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date'],
            'received_date' => ['nullable', 'date'],
            'reference_type' => ['nullable', 'string'],
            'reference_id' => ['nullable', 'integer'],
            'reference_number' => ['nullable', 'string'],
            'idempotency_key' => ['nullable', 'string', 'max:191'],
            'narration' => ['nullable', 'string'],
            'transaction_date' => ['nullable', 'date'],
            'movement_date_en' => ['nullable', 'date'],
            'movement_date_np' => ['nullable', 'string'],
            'created_by' => ['nullable', 'integer'],
        ];
    }

    /**
     * Ensure at least one of the type resolvers is supplied.
     *
     * @return array<string, mixed>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('stock_transaction_type_id') && ! $this->filled('type_code')) {
                    $validator->errors()->add('type_code', 'Either stock_transaction_type_id or type_code is required.');
                }
            },
        ];
    }
}
