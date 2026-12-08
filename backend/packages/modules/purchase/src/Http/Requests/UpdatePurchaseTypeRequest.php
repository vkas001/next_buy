<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\AccountGroup;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePurchaseTypeRequest extends FormRequest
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
        // Route params resolve to the bare id string, never a bound model.
        $id = $this->route('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(PurchaseType::class, 'name')->ignore($id)],
            'alias' => ['nullable', 'string', 'max:255'],
            'print_name' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255', Rule::unique(PurchaseType::class, 'code')->ignore($id)],
            'purchase_nature' => ['sometimes', 'required', 'string', 'max:100'],
            'tax_mode' => ['nullable', 'string', 'max:100'],
            'default_tax_category_id' => ['nullable', 'integer', Rule::exists(TaxCategory::class, 'id')],
            'default_company_account_id' => ['nullable', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'supplier_account_group_id' => ['nullable', 'integer', Rule::exists(AccountGroup::class, 'id')],
            'inventory_effect' => ['sometimes', 'boolean'],
            'accounting_effect' => ['sometimes', 'boolean'],
            'bill_sundry_enabled' => ['sometimes', 'boolean'],
            'tds_applicable' => ['sometimes', 'boolean'],
            'excise_applicable' => ['sometimes', 'boolean'],
            'vat_claimable' => ['sometimes', 'boolean'],
            'reverse_charge_applicable' => ['sometimes', 'boolean'],
            'allow_item_entry' => ['sometimes', 'boolean'],
            'allow_service_entry' => ['sometimes', 'boolean'],
            'allow_expense_entry' => ['sometimes', 'boolean'],
            'require_supplier_invoice_no' => ['sometimes', 'boolean'],
            'require_customs_document' => ['sometimes', 'boolean'],
            'require_pan_vat_no' => ['sometimes', 'boolean'],
            'affect_costing' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'document_template_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string'],
        ];
    }
}
