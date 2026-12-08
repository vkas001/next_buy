<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Full replacement of the order header + lines. Client totals are ignored;
     * the service recomputes every amount (skill D6).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'purchase_type_id' => ['nullable', 'integer', Rule::exists(PurchaseType::class, 'id')],
            'supplier_account_id' => ['sometimes', 'required', 'integer', Rule::exists(Account::class, 'id')],
            'order_date' => ['sometimes', 'required', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'delivery_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'terms_conditions' => ['nullable', 'string'],
            'shipping_cost' => ['nullable', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_unit_id' => ['required', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.quantity_ordered' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.tax_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.notes' => ['nullable', 'string'],
        ];
    }
}
