<?php

namespace Ibiz\Modules\Billing\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Illuminate\Database\Seeder;

class BillSundrySeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('bill_sundries')) {
            return;
        }

        foreach ($this->companyIds() as $companyId) {
            $branchId = $this->hasColumn('bill_sundries', 'branch_id') ? $this->defaultBranchId($companyId) : null;

            $vatTaxCategoryId = $this->taxCategoryId($companyId, 'VAT 13%', $branchId)
                ?? $this->taxCategoryId($companyId, 'VAT 13%', null);
            $outputVatAccount = $this->accountId($companyId, 'Output VAT', $branchId)
                ?? $this->accountId($companyId, 'Output VAT', null);
            $inputVatAccount = $this->accountId($companyId, 'Input VAT', $branchId)
                ?? $this->accountId($companyId, 'Input VAT', null);
            $tdsAccount = $this->accountId($companyId, 'TDS Payable', $branchId)
                ?? $this->accountId($companyId, 'TDS Payable', null);
            $excisePayable = $this->accountId($companyId, 'Excise Duty Payable', $branchId)
                ?? $this->accountId($companyId, 'Excise Duty Payable', null);
            $serviceChargeIncome = $this->accountId($companyId, 'Service Charge Income', $branchId)
                ?? $this->accountId($companyId, 'Service Charge Income', null);
            $roundedOff = $this->accountId($companyId, 'Rounded Off', $branchId)
                ?? $this->accountId($companyId, 'Rounded Off', null);
            $customsDuty = $this->accountId($companyId, 'Customs Duty', $branchId)
                ?? $this->accountId($companyId, 'Customs Duty', null);
            $clearingAgent = $this->accountId($companyId, 'Clearing Agent Payable', $branchId)
                ?? $this->accountId($companyId, 'Clearing Agent Payable', null);
            $freight = $this->accountId($companyId, 'Freight & Forwarding Charges', $branchId)
                ?? $this->accountId($companyId, 'Freight & Forwarding Charges', null);

            foreach ($this->rows() as $row) {
                $resolvedAccountId = match ($row['name']) {
                    'VAT' => $outputVatAccount,
                    'TDS' => $tdsAccount,
                    'Excise Duty' => $excisePayable,
                    'Service Charge' => $serviceChargeIncome,
                    'Round Off (+)', 'Round Off (-)' => $roundedOff,
                    'Customs Duty' => $customsDuty,
                    'Clearing Charge' => $clearingAgent,
                    'Freight', 'Freight & Forwarding Charges' => $freight,
                    default => null,
                };

                $this->upsertByName('bill_sundries', $companyId, $row['name'], [
                    'alias' => $row['name'],
                    'print_name' => $row['name'],
                    'code' => $row['code'],
                    'type' => $row['type'],
                    'sundry_type' => $row['sundry_type'],
                    'value_type' => $row['value_type'],
                    'amount' => $row['value'],
                    'value' => $row['value'],
                    'calculation_base' => $row['calculation_base'],
                    'affect_type' => $row['affect_type'],
                    'taxable_effect' => $row['taxable_effect'],
                    'is_vat_applicable' => false,
                    'vat_tax_category_id' => null,
                    'is_tds_applicable' => $row['name'] === 'TDS',
                    'tds_section' => $row['name'] === 'TDS' ? 'General' : null,
                    'tds_rate' => $row['name'] === 'TDS' ? 0 : 0,
                    'is_excise_applicable' => $row['name'] === 'Excise Duty',
                    'excise_rate' => $row['name'] === 'Excise Duty' ? 0 : 0,
                    'account_id' => $resolvedAccountId,
                    'payable_account_id' => $row['name'] === 'VAT' ? $outputVatAccount : ($row['name'] === 'TDS' ? $tdsAccount : ($row['name'] === 'Excise Duty' ? $excisePayable : null)),
                    'receivable_account_id' => $row['name'] === 'VAT' ? $inputVatAccount : null,
                    'apply_on_sales' => $row['apply_on_sales'],
                    'apply_on_purchase' => $row['apply_on_purchase'],
                    'apply_on_sales_return' => false,
                    'apply_on_purchase_return' => false,
                    'auto_apply' => $row['auto_apply'],
                    'allow_manual_edit' => true,
                    'show_on_invoice' => true,
                    'print_order' => $row['print_order'],
                    'rounding_method' => $row['rounding_method'],
                    'rounding_precision' => 2,
                    'is_system' => true,
                    'is_default' => in_array($row['name'], ['VAT', 'Discount', 'Round Off (+)', 'Round Off (-)'], true),
                    'is_active' => true,
                ], $branchId);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function rows(): array
    {
        return [
            ['name' => 'VAT', 'code' => 'VAT', 'type' => 'addition', 'sundry_type' => 'vat', 'value_type' => 'percentage', 'value' => 13, 'calculation_base' => 'taxable_amount', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => true, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 5, 'rounding_method' => null],
            ['name' => 'Discount', 'code' => 'DISC', 'type' => 'deduction', 'sundry_type' => 'discount', 'value_type' => 'percentage', 'value' => 0, 'calculation_base' => 'gross_amount', 'affect_type' => 'decrease_bill', 'taxable_effect' => 'before_vat', 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 1, 'rounding_method' => null],
            ['name' => 'Round Off (+)', 'code' => 'ROUNDP', 'type' => 'addition', 'sundry_type' => 'rounding', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 7, 'rounding_method' => 'nearest'],
            ['name' => 'Round Off (-)', 'code' => 'ROUNDM', 'type' => 'deduction', 'sundry_type' => 'rounding', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'decrease_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 7, 'rounding_method' => 'nearest'],
            ['name' => 'Freight', 'code' => 'FRT', 'type' => 'addition', 'sundry_type' => 'freight', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 2, 'rounding_method' => null],
            ['name' => 'Freight & Forwarding Charges', 'code' => 'FRTFWD', 'type' => 'addition', 'sundry_type' => 'freight', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 2, 'rounding_method' => null],
            ['name' => 'Packing Charge', 'code' => 'PACK', 'type' => 'addition', 'sundry_type' => 'packing', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 3, 'rounding_method' => null],
            ['name' => 'Insurance Charge', 'code' => 'INS', 'type' => 'addition', 'sundry_type' => 'insurance', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 3, 'rounding_method' => null],
            ['name' => 'TDS', 'code' => 'TDS', 'type' => 'deduction', 'sundry_type' => 'tds', 'value_type' => 'percentage', 'value' => 0, 'calculation_base' => 'taxable_amount', 'affect_type' => 'decrease_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => false, 'apply_on_purchase' => true, 'print_order' => 6, 'rounding_method' => null],
            ['name' => 'Excise Duty', 'code' => 'EXC', 'type' => 'addition', 'sundry_type' => 'excise', 'value_type' => 'percentage', 'value' => 0, 'calculation_base' => 'taxable_amount', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => true, 'print_order' => 4, 'rounding_method' => null],
            ['name' => 'Service Charge', 'code' => 'SRC', 'type' => 'addition', 'sundry_type' => 'service_charge', 'value_type' => 'percentage', 'value' => 0, 'calculation_base' => 'gross_amount', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => false, 'print_order' => 3, 'rounding_method' => null],
            ['name' => 'Customs Duty', 'code' => 'CUST', 'type' => 'addition', 'sundry_type' => 'other', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => false, 'apply_on_purchase' => true, 'print_order' => 4, 'rounding_method' => null],
            ['name' => 'Clearing Charge', 'code' => 'CLR', 'type' => 'addition', 'sundry_type' => 'other', 'value_type' => 'fixed', 'value' => 0, 'calculation_base' => 'manual', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => false, 'apply_on_purchase' => true, 'print_order' => 4, 'rounding_method' => null],
            ['name' => 'Commission', 'code' => 'COMM', 'type' => 'addition', 'sundry_type' => 'commission', 'value_type' => 'percentage', 'value' => 0, 'calculation_base' => 'gross_amount', 'affect_type' => 'increase_bill', 'taxable_effect' => null, 'auto_apply' => false, 'apply_on_sales' => true, 'apply_on_purchase' => false, 'print_order' => 3, 'rounding_method' => null],
        ];
    }
}
