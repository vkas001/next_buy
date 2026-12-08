<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Billing\Models\BillSundryType;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Purchase\Models\GoodReceiptItem;
use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Ibiz\Modules\Purchase\Models\PurchaseOrder;
use Ibiz\Modules\Purchase\Models\PurchaseOrderItem;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a purchase bill update. Only draft bills are editable; totals and
 * the document number remain server-authoritative.
 */
class UpdatePurchaseBillRequest extends FormRequest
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
            'fiscal_year_id' => ['sometimes', 'required', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'supplier_account_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'purchase_type_id' => ['sometimes', 'nullable', 'integer', Rule::exists(PurchaseType::class, 'id')],
            'supplier_bill_no' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bill_date' => ['sometimes', 'required', 'date'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'source_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'source_id' => ['sometimes', 'nullable', 'integer', 'min:1'],

            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.item_id' => ['required_with:items', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_variant_id' => ['nullable', 'integer', Rule::exists(ItemVariant::class, 'id')],
            'items.*.item_unit_id' => ['nullable', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.purchase_order_id' => ['nullable', 'integer', Rule::exists(PurchaseOrder::class, 'id')],
            'items.*.purchase_order_item_id' => ['nullable', 'integer', Rule::exists(PurchaseOrderItem::class, 'id')],
            'items.*.good_receipt_note_id' => ['nullable', 'integer', Rule::exists(GoodReceiptNote::class, 'id')],
            'items.*.good_receipt_item_id' => ['nullable', 'integer', Rule::exists(GoodReceiptItem::class, 'id')],
            'items.*.quantity' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.rate' => ['required_with:items', 'integer', 'min:0'],
            'items.*.discount_amount' => ['sometimes', 'integer', 'min:0'],
            'items.*.tax_amount' => ['sometimes', 'integer', 'min:0'],

            'sundries' => ['sometimes', 'array'],
            'sundries.*.label' => ['required_with:sundries', 'string', 'max:255'],
            'sundries.*.bill_sundry_type_id' => ['nullable', 'integer', Rule::exists(BillSundryType::class, 'id')],
            'sundries.*.calc_type' => ['nullable', 'in:flat,percentage'],
            'sundries.*.apply_on' => ['nullable', 'in:taxable_amount,running_total'],
            'sundries.*.nature' => ['nullable', 'in:addition,deduction'],
            'sundries.*.rate' => ['nullable', 'numeric'],
            'sundries.*.amount' => ['required_with:sundries', 'integer'],
            'sundries.*.sort_order' => ['nullable', 'integer', 'min:0'],

            // Server-authoritative — never accepted from the client.
            'bill_no' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'discount_total' => ['prohibited'],
            'tax_total' => ['prohibited'],
            'sundry_total' => ['prohibited'],
            'grand_total' => ['prohibited'],
            'paid_amount' => ['prohibited'],
            'balance_amount' => ['prohibited'],
            'status' => ['prohibited'],
            'posted_at' => ['prohibited'],
            'posted_by' => ['prohibited'],
            'cancelled_at' => ['prohibited'],
            'cancelled_by' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bill_no.prohibited' => 'The bill number is assigned by the server.',
            'subtotal.prohibited' => 'Bill totals are computed by the server.',
            'discount_total.prohibited' => 'Bill totals are computed by the server.',
            'tax_total.prohibited' => 'Bill totals are computed by the server.',
            'sundry_total.prohibited' => 'Bill totals are computed by the server.',
            'grand_total.prohibited' => 'Bill totals are computed by the server.',
            'paid_amount.prohibited' => 'Payment amounts are managed by the server.',
            'balance_amount.prohibited' => 'Balance amounts are computed by the server.',
        ];
    }
}
