<?php

namespace Database\Seeders\Tenant;

use App\Models\Company;
use Ibiz\Modules\Billing\Models\BillSundryType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BillSundryTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'VAT', 'alias' => 'Value Added Tax', 'calc_type' => 'percentage', 'apply_on' => 'taxable_amount', 'nature' => 'addition', 'default_rate' => 13.000, 'affects_tax_summary' => true, 'sort_order' => 50],
            ['name' => 'Discount', 'alias' => 'Discount', 'calc_type' => 'percentage', 'apply_on' => 'taxable_amount', 'nature' => 'deduction', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 10],
            ['name' => 'Round Off', 'alias' => 'Rounding', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 80],
            ['name' => 'Freight', 'alias' => 'Freight & Forwarding', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 20],
            ['name' => 'TDS', 'alias' => 'Tax Deducted at Source', 'calc_type' => 'percentage', 'apply_on' => 'taxable_amount', 'nature' => 'deduction', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 60],
            ['name' => 'Excise Duty', 'alias' => 'Excise Duty', 'calc_type' => 'percentage', 'apply_on' => 'taxable_amount', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 40],
            ['name' => 'Packing Charge', 'alias' => 'Packing Charges', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 30],
            ['name' => 'Insurance Charge', 'alias' => 'Insurance', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 30],
            ['name' => 'Service Charge', 'alias' => 'Service Charge', 'calc_type' => 'percentage', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 30],
            ['name' => 'Customs Duty', 'alias' => 'Customs Duty', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 40],
            ['name' => 'Clearing Charge', 'alias' => 'Clearing Agent Charges', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 40],
            ['name' => 'Commission', 'alias' => 'Commission', 'calc_type' => 'percentage', 'apply_on' => 'running_total', 'nature' => 'addition', 'default_rate' => null, 'affects_tax_summary' => false, 'sort_order' => 30],
        ];

        $companies = $this->resolveCompanies();

        BillSundryType::withoutTenantScopeForce(function () use ($companies, $types) {
            foreach ($companies as $company) {
                foreach ($types as $type) {
                    BillSundryType::withoutGlobalScope('tenant_filter')->updateOrCreate(
                        [
                            'company_id' => $company->id,
                            'name' => $type['name'],
                        ],
                        array_merge($type, ['company_id' => $company->id]),
                    );
                }
            }
        });
    }

    /**
     * @return array<int, object{id: int}>
     */
    protected function resolveCompanies(): array
    {
        if (! Schema::hasTable('companies')) {
            $this->command?->warn('Companies table does not exist. Skipping bill sundry types.');
            $this->command?->warn('Ensure the company database was migrated before seeding (CompanyDatabaseManager::provision runs migrate before seed).');

            return [];
        }

        $companies = Company::all()->all();
        if (! empty($companies)) {
            return $companies;
        }

        $this->command?->warn('No companies found. Creating a default company...');
        $id = DB::table('companies')->insertGetId([
            'name' => 'Default Company',
            'email' => 'default@company.com',
            'date_type' => 'BS',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [(object) ['id' => (int) $id]];
    }
}

