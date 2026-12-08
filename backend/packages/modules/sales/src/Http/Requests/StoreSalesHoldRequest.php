<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Park a held / layaway cart. `deposit_minor` is integer minor units; totals,
 * status, hold number and creator stay server-owned.
 */
class StoreSalesHoldRequest extends FormRequest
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
            'fiscal_year_id' => ['nullable', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'sales_document_type_id' => ['nullable', 'integer', Rule::exists(SalesDocumentType::class, 'id')],
            'customer_id' => ['nullable', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'account_id' => ['nullable', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'sales_person_id' => ['nullable', 'integer'],
            'series' => ['nullable', 'string', 'max:20'],
            'payment_terms' => ['nullable', 'string', Rule::in(['cash', 'credit', 'card', 'cheque', 'online'])],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'pickup_on' => ['nullable', 'date'],
            'deposit_minor' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_unit_id' => ['required', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.item_variant_id' => ['nullable', 'integer'],
            'items.*.stock_batch_id' => ['nullable', 'integer'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'integer', 'min:0'],
            'items.*.discount_type' => ['nullable', 'string', Rule::in(['percentage', 'fixed'])],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.tax_id' => ['nullable', 'integer'],
            'items.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.cess_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.line_no' => ['nullable', 'integer', 'min:1'],
            'items.*.notes' => ['nullable', 'string'],
        ];
    }
}
