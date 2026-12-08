<?php

namespace Ibiz\Modules\Purchase\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Illuminate\Database\Seeder;

class PurchaseTypeSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('purchase_types')) {
            return;
        }

        foreach ($this->companyIds() as $companyId) {
            $branchId = $this->defaultBranchId($companyId);

            foreach ($this->purchaseTypes() as $row) {
                $taxCategoryId = $row['tax_category'] !== null
                    ? ($this->taxCategoryId($companyId, $row['tax_category'], $branchId)
                        ?? $this->taxCategoryId($companyId, $row['tax_category'], null))
                    : null;

                $accountId = $row['account'] !== null
                    ? ($this->accountId($companyId, $row['account'], $branchId)
                        ?? $this->accountId($companyId, $row['account'], null))
                    : null;

                $supplierGroupId = $this->accountGroupId($companyId, 'Accounts Payable / Sundry Creditors', $branchId)
                    ?? $this->accountGroupId($companyId, 'Accounts Payable / Sundry Creditors', null);

                $this->upsertByName('purchase_types', $companyId, $row['name'], [
                    'alias' => $row['name'],
                    'print_name' => $row['name'],
                    'code' => $row['code'],
                    'purchase_nature' => $row['purchase_nature'],
                    'tax_mode' => $row['tax_mode'],
                    'default_tax_category_id' => $taxCategoryId,
                    'default_company_account_id' => $accountId,
                    'supplier_account_group_id' => $supplierGroupId,
                    'inventory_effect' => $row['inventory_effect'],
                    'accounting_effect' => true,
                    'bill_sundry_enabled' => true,
                    'tds_applicable' => $row['tds_applicable'],
                    'excise_applicable' => false,
                    'vat_claimable' => $row['vat_claimable'],
                    'reverse_charge_applicable' => $row['reverse_charge_applicable'],
                    'allow_item_entry' => $row['allow_item_entry'],
                    'allow_service_entry' => $row['allow_service_entry'],
                    'allow_expense_entry' => false,
                    'require_supplier_invoice_no' => false,
                    'require_customs_document' => $row['require_customs_document'],
                    'require_pan_vat_no' => false,
                    'affect_costing' => $row['affect_costing'],
                    'is_default' => $row['name'] === 'Local Goods',
                    'is_system' => true,
                    'is_active' => true,
                    'description' => 'Nepal purchase type',
                ], null);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function purchaseTypes(): array
    {
        return [
            ['name' => 'Local Goods', 'code' => 'LOCAL_GOODS', 'purchase_nature' => 'local_goods', 'tax_mode' => 'taxable', 'tax_category' => 'VAT 13%', 'account' => 'Local Taxable Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'Local Service', 'code' => 'LOCAL_SERVICE', 'purchase_nature' => 'local_service', 'tax_mode' => 'taxable', 'tax_category' => 'Service VAT', 'account' => 'Service Purchase', 'inventory_effect' => false, 'allow_item_entry' => false, 'allow_service_entry' => true, 'tds_applicable' => true, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'Import Goods', 'code' => 'IMPORT_GOODS', 'purchase_nature' => 'import_goods', 'tax_mode' => 'taxable', 'tax_category' => 'Import VAT', 'account' => 'Import Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => true, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'Import Service', 'code' => 'IMPORT_SERVICE', 'purchase_nature' => 'import_service', 'tax_mode' => 'taxable', 'tax_category' => 'Service VAT', 'account' => 'Service Purchase', 'inventory_effect' => false, 'allow_item_entry' => false, 'allow_service_entry' => true, 'tds_applicable' => true, 'reverse_charge_applicable' => true, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'VAT 13% Purchase', 'code' => 'VAT13_PUR', 'purchase_nature' => 'local_goods', 'tax_mode' => 'taxable', 'tax_category' => 'VAT 13%', 'account' => 'Local Taxable Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'VAT Exempt Purchase', 'code' => 'VAT_EXEMPT_PUR', 'purchase_nature' => 'exempt_purchase', 'tax_mode' => 'exempt', 'tax_category' => 'VAT Exempt', 'account' => 'Exempt Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => false, 'affect_costing' => true],
            ['name' => 'Item-wise VAT Purchase', 'code' => 'ITEM_VAT_PUR', 'purchase_nature' => 'local_goods', 'tax_mode' => 'mixed', 'tax_category' => null, 'account' => 'Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'VAT Inclusive Purchase', 'code' => 'VAT_INCL_PUR', 'purchase_nature' => 'local_goods', 'tax_mode' => 'inclusive', 'tax_category' => 'VAT 13%', 'account' => 'Local Taxable Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'Capital Purchase', 'code' => 'CAP_PUR', 'purchase_nature' => 'capital_goods', 'tax_mode' => 'taxable', 'tax_category' => 'VAT 13%', 'account' => 'Capital Purchase', 'inventory_effect' => false, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => false],
            ['name' => 'Non VAT Purchase', 'code' => 'NON_VAT_PUR', 'purchase_nature' => 'non_vat_purchase', 'tax_mode' => 'non_vat', 'tax_category' => 'Non-VAT', 'account' => 'Local Non-VAT Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => false, 'affect_costing' => true],
            ['name' => 'Zero Rated Purchase', 'code' => 'ZERO_PUR', 'purchase_nature' => 'zero_rated_purchase', 'tax_mode' => 'zero_rated', 'tax_category' => 'VAT Zero Rated', 'account' => 'Zero Rated Purchase', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => false, 'affect_costing' => true],
            ['name' => 'Purchase Return', 'code' => 'PUR_RET', 'purchase_nature' => 'purchase_return', 'tax_mode' => 'mixed', 'tax_category' => null, 'account' => 'Purchase Return', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
            ['name' => 'Debit Note Purchase', 'code' => 'DB_NOTE_PUR', 'purchase_nature' => 'debit_note_purchase', 'tax_mode' => 'mixed', 'tax_category' => null, 'account' => 'Purchase Return', 'inventory_effect' => true, 'allow_item_entry' => true, 'allow_service_entry' => false, 'tds_applicable' => false, 'reverse_charge_applicable' => false, 'require_customs_document' => false, 'vat_claimable' => true, 'affect_costing' => true],
        ];
    }
}
