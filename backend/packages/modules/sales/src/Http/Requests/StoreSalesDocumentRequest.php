<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSalesDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Client totals, status, number, stock flags and creator are never accepted
     * — the service forces `draft` and recomputes every amount (skill D6).
     * Company-tier tables use model-based rules so they resolve on the company
     * connection (company-tier-validation rule).
     *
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
            'document_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'delivery_date' => ['nullable', 'date'],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'payment_terms' => ['nullable', 'string', Rule::in(['cash', 'credit', 'card', 'cheque', 'online'])],
            'credit_days' => ['nullable', 'integer', 'min:0'],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'series' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string'],
            'terms_conditions' => ['nullable', 'string'],
            'shipping_address' => ['nullable', 'string', 'max:255'],
            'billing_address' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_unit_id' => ['required', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.item_variant_id' => ['nullable', 'integer', Rule::exists(ItemVariant::class, 'id')],
            'items.*.stock_batch_id' => ['nullable', 'integer', Rule::exists(StockBatch::class, 'id')],
            'items.*.description' => ['nullable', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'integer', 'min:0'],
            'items.*.discount_type' => ['nullable', 'string', Rule::in(['percentage', 'fixed'])],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.tax_id' => ['nullable', 'integer', Rule::exists(TaxCategory::class, 'id')],
            'items.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.cess_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.line_no' => ['nullable', 'integer', 'min:1'],
            'items.*.notes' => ['nullable', 'string'],
            'sundries' => ['sometimes', 'array'],
            'sundries.*.bill_sundry_type_id' => ['nullable', 'integer'],
            'sundries.*.label' => ['nullable', 'string', 'max:255'],
            'sundries.*.calc_type' => ['nullable', 'string', Rule::in(['flat', 'percentage'])],
            'sundries.*.apply_on' => ['nullable', 'string', Rule::in(['taxable_amount', 'running_total'])],
            'sundries.*.nature' => ['nullable', 'string', Rule::in(['addition', 'deduction'])],
            'sundries.*.rate' => ['nullable', 'numeric'],
            'sundries.*.amount' => ['nullable', 'integer'],
            'sundries.*.affects_tax_summary' => ['nullable', 'boolean'],
            'sundries.*.sort_order' => ['nullable', 'integer'],
        ];
    }
}
