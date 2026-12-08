<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Client totals and rates are never accepted — PurchaseReturnService
     * recomputes every line from the original bill line snapshot and blocks
     * over-return against the remaining returnable quantity.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fiscal_year_id' => ['nullable', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'purchase_bill_id' => ['required', 'integer', Rule::exists(PurchaseBill::class, 'id')],
            'supplier_account_id' => ['nullable', 'integer', Rule::exists(Account::class, 'id')],
            'return_date' => ['nullable', 'date'],
            'supplier_note_number' => ['nullable', 'string', 'max:100'],
            'supplier_note_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'narration' => ['nullable', 'string'],
            'reverse_tds' => ['nullable', 'boolean'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_bill_item_id' => ['required', 'integer', Rule::exists(PurchaseBillItem::class, 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.rate' => ['nullable', 'integer', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.warehouse_id' => ['nullable', 'integer', 'min:1'],
            'items.*.reason' => ['nullable', 'string'],
            'items.*.notes' => ['nullable', 'string'],
        ];
    }
}
