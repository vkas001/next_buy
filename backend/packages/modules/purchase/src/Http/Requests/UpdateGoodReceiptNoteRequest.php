<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Purchase\Models\PurchaseOrder;
use Ibiz\Modules\Purchase\Models\PurchaseOrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateGoodReceiptNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'purchase_order_id' => ['nullable', 'integer', Rule::exists(PurchaseOrder::class, 'id')],
            'supplier_account_id' => ['sometimes', 'integer', 'exists:accounts,id'],
            'receipt_date' => ['sometimes', 'date'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:255'],
            'supplier_invoice_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],

            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['nullable', 'integer', Rule::exists(PurchaseOrderItem::class, 'id')],
            'items.*.item_id' => ['required_with:items', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_unit_id' => ['required_with:items', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.stock_batch_id' => ['nullable', 'integer', Rule::exists(StockBatch::class, 'id')],
            'items.*.quantity_received' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.quantity_accepted' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.quantity_rejected' => ['nullable', 'numeric', 'min:0'],
            'items.*.rejection_reason' => ['nullable', 'string', 'max:255'],
            'items.*.unit_cost' => ['required_with:items', 'integer', 'min:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:255'],
            'items.*.manufacturing_date' => ['nullable', 'date'],
            'items.*.expiry_date' => ['nullable', 'date', 'after_or_equal:items.*.manufacturing_date'],

            'landed_costs' => ['sometimes', 'array'],
            'landed_costs.*.name' => ['required_with:landed_costs', 'string', 'max:120'],
            'landed_costs.*.code' => ['nullable', 'string', 'max:50'],
            'landed_costs.*.amount' => ['required_with:landed_costs', 'integer', 'min:0'],
            'landed_costs.*.allocation_basis' => ['nullable', Rule::in(['value', 'quantity'])],
            'landed_costs.*.company_account_id' => ['nullable', 'integer'],
            'landed_costs.*.supplier_account_id' => ['nullable', 'integer', Rule::exists(Account::class, 'id')],
            'landed_costs.*.notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('items', []) as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $received = round((float) ($item['quantity_received'] ?? 0), 3);
                    $accepted = round((float) ($item['quantity_accepted'] ?? 0), 3);
                    $rejected = round((float) ($item['quantity_rejected'] ?? ($received - $accepted)), 3);

                    if (abs(($accepted + $rejected) - $received) > 0.0005) {
                        $validator->errors()->add(
                            "items.{$index}.quantity_accepted",
                            'quantity_accepted + quantity_rejected must equal quantity_received.'
                        );
                    }
                }
            },
        ];
    }
}
