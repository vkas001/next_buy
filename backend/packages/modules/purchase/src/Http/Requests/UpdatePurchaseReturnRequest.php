<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePurchaseReturnRequest extends FormRequest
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
            'supplier_account_id' => ['sometimes', 'integer', Rule::exists(Account::class, 'id')],
            'return_date' => ['sometimes', 'date'],
            'supplier_note_number' => ['nullable', 'string', 'max:100'],
            'supplier_note_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'narration' => ['nullable', 'string'],
            'reverse_tds' => ['nullable', 'boolean'],

            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.purchase_bill_item_id' => ['required_with:items', 'integer', Rule::exists(PurchaseBillItem::class, 'id')],
            'items.*.quantity' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.rate' => ['nullable', 'integer', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.warehouse_id' => ['nullable', 'integer', 'min:1'],
            'items.*.reason' => ['nullable', 'string'],
            'items.*.notes' => ['nullable', 'string'],
        ];
    }
}
