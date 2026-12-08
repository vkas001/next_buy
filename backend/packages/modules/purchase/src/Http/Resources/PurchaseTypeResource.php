<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'alias' => $this->alias,
            'print_name' => $this->print_name,
            'code' => $this->code,
            'purchase_nature' => $this->purchase_nature,
            'tax_mode' => $this->tax_mode,
            'default_tax_category_id' => $this->default_tax_category_id,
            // The column is default_company_account_id; the frontend contract
            // names it default_account_id, so expose both.
            'default_company_account_id' => $this->default_company_account_id,
            'default_account_id' => $this->default_company_account_id,
            'supplier_account_group_id' => $this->supplier_account_group_id,
            'inventory_effect' => (bool) $this->inventory_effect,
            'accounting_effect' => (bool) $this->accounting_effect,
            'bill_sundry_enabled' => (bool) $this->bill_sundry_enabled,
            'tds_applicable' => (bool) $this->tds_applicable,
            'excise_applicable' => (bool) $this->excise_applicable,
            'vat_claimable' => (bool) $this->vat_claimable,
            'reverse_charge_applicable' => (bool) $this->reverse_charge_applicable,
            'allow_item_entry' => (bool) $this->allow_item_entry,
            'allow_service_entry' => (bool) $this->allow_service_entry,
            'allow_expense_entry' => (bool) $this->allow_expense_entry,
            'require_supplier_invoice_no' => (bool) $this->require_supplier_invoice_no,
            'require_customs_document' => (bool) $this->require_customs_document,
            'require_pan_vat_no' => (bool) $this->require_pan_vat_no,
            'affect_costing' => (bool) $this->affect_costing,
            'is_default' => (bool) $this->is_default,
            'is_system' => (bool) $this->is_system,
            'is_active' => (bool) $this->is_active,
            'document_template_id' => $this->document_template_id,
            'description' => $this->description,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
