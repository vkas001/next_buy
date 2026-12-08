<?php

namespace Ibiz\Modules\Sales\Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Parties\Models\PartyProfile;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentItem;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SalesDocumentSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('companies')) {
            return;
        }

        if (! Schema::hasTable('sales_documents')) {
            return;
        }

        try {
            Company::query()->each(function (Company $company): void {
                $this->seedManjushreeInvoice($company);
            });
        } catch (\Throwable $e) {
            Log::warning('SalesDocumentSeeder: '.$e->getMessage());
        }
    }

    private function seedManjushreeInvoice(Company $company): void
    {
        $companyId = (int) $company->id;

        // Always update company info regardless of other checks
        $this->ensureCompanyInfo($companyId);
        $this->ensureVatEnabled($companyId);

        $branch = Branch::where('company_id', $companyId)->first();
        if (! $branch) {
            return;
        }

        $fiscalYear = FiscalYear::where('company_id', $companyId)->where('is_current', true)->first();
        if (! $fiscalYear) {
            return;
        }

        $docType = SalesDocumentType::withoutGlobalScope('tenant_filter')
            ->where('company_id', $companyId)->where('code', 'invoice')->first();
        if (! $docType) {
            return;
        }

        $adminUser = User::first();
        if (! $adminUser) {
            return;
        }

        if (SalesDocument::withoutGlobalScope('tenant_filter')
            ->where('company_id', $companyId)
            ->where('document_number', '082/83-00368')
            ->exists()) {
            return;
        }

        DB::transaction(function () use ($companyId, $branch, $fiscalYear, $docType, $adminUser): void {
            $branchId = (int) $branch->id;
            $fiscalYearId = (int) $fiscalYear->id;

            // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Items ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
            $itemType = ItemType::where('company_id', $companyId)->where('slug', 'service')->first()
                ?? ItemType::where('company_id', $companyId)->first();
            if (! $itemType) {
                return;
            }

            $serviceGroup = ItemGroup::where('company_id', $companyId)->where('name', 'Services')->first();
            $medicineGroup = ItemGroup::where('company_id', $companyId)->where('name', 'Medicine / Expiry Items')->first()
                ?? ItemGroup::where('company_id', $companyId)->first();

            $itemDefs = [
                [
                    'name' => 'OPD Consultation Fee - General Medicine',
                    'slug' => 'opd-consultation-fee',
                    'code' => 'OPD-CONSULT',
                    'desc' => 'OPD Consultation Fee - General Medicine',
                    'group' => $serviceGroup, 'unit' => 'Visit', 'rate' => 70000,
                    'hsn' => 'Service | Dr. A. Basnet, MD', 'track' => false,
                ],
                [
                    'name' => 'Complete Blood Count (CBC)',
                    'slug' => 'complete-blood-count', 'code' => 'CBC-LAB',
                    'desc' => 'Complete Blood Count (CBC)',
                    'group' => $serviceGroup, 'unit' => 'Test', 'rate' => 45000,
                    'hsn' => 'Lab Test | Report No: LR-2026-009214', 'track' => false,
                ],
                [
                    'name' => 'Pantoprazole 40mg (10 tabs)',
                    'slug' => 'pantoprazole-40mg', 'code' => 'MED-PANTO',
                    'desc' => 'Tab. Pantoprazole 40mg (10 tabs)',
                    'group' => $medicineGroup, 'unit' => 'Strip', 'rate' => 12000,
                    'hsn' => 'HS Code: 3004.90 | Brand: Cipla', 'track' => false,
                ],
                [
                    'name' => 'Sucralfate (10 tabs)',
                    'slug' => 'sucralfate', 'code' => 'MED-SUCR',
                    'desc' => 'Tab. Sucralfate (10 tabs)',
                    'group' => $medicineGroup, 'unit' => 'Strip', 'rate' => 9500,
                    'hsn' => 'HS Code: 3004.90 | Brand: Sun Pharma', 'track' => false,
                ],
            ];

            $itemIds = [];
            foreach ($itemDefs as $idx => $def) {
                $item = Item::firstOrCreate(
                    ['company_id' => $companyId, 'code' => $def['code']],
                    [
                        'branch_id' => null,
                        'item_group_id' => $def['group']?->id,
                        'name' => $def['name'],
                        'slug' => $def['slug'],
                        'description' => $def['desc'],
                        'alias' => $def['name'],
                        'print_name' => $def['name'],
                        'item_type_id' => $itemType->id,
                        'hsn_code' => $def['hsn'],
                        'track_inventory' => $def['track'],
                        'is_active' => true,
                    ]
                );

                ItemUnit::firstOrCreate(
                    ['item_id' => $item->id, 'is_main' => true],
                    [
                        'name' => $def['unit'],
                        'short_name' => $def['unit'],
                        'conversion_factor' => 1,
                        'is_active' => true,
                        'category' => 'count',
                    ]
                );

                $itemIds[$idx] = (int) $item->id;
            }

            $itemUnitByItemId = [];
            foreach ($itemIds as $id) {
                $u = ItemUnit::where('item_id', $id)->where('is_main', true)->first(['id']);
                if ($u) {
                    $itemUnitByItemId[$id] = (int) $u->id;
                }
            }

            // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Customer ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
            $debtorGroupId = $this->accountGroupId($companyId, 'Accounts Receivable / Sundry Debtors');
            $customerAccount = Account::firstOrCreate(
                ['company_id' => $companyId, 'name' => 'Sunita Rai'],
                [
                    'code' => 'CUST-SUNITA-RAI',
                    'alias' => 'sunita_rai',
                    'print_name' => 'Sunita Rai',
                    'account_group_id' => $debtorGroupId,
                    'default_balance_type' => 'D',
                    'is_active' => true,
                ]
            );

            $customerBridge = CompanyAccount::firstOrCreate(
                ['company_id' => $companyId, 'account_id' => $customerAccount->id],
                ['code' => 'CUST-SUNITA-RAI', 'is_active' => true]
            );

            if (Schema::hasTable('party_profiles')) {
                PartyProfile::firstOrCreate(
                    ['company_account_id' => $customerBridge->id],
                    [
                        'party_type' => 'customer',
                        'is_customer' => true,
                        'pan' => '123XXX',
                        'mobile' => '98XXXXXXXX',
                        'billing_address' => 'Itahari-07, Sunsari, Nepal',
                        'is_active' => true,
                    ]
                );
            }

            // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Sales Document ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
            $docDate = Carbon::create(2026, 3, 24);

            $document = SalesDocument::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'fiscal_year_id' => $fiscalYearId,
                'customer_id' => $customerAccount->id,
                'document_number' => '082/83-00368',
                'sales_document_type_id' => $docType->id,
                'document_status' => 'posted',
                'document_date' => $docDate,
                'invoice_date' => $docDate,
                'payment_terms' => 'cash',
                'subtotal' => 136500,
                'discount_amount' => 0,
                'tax_amount' => 17745,
                'bill_sundry_amount' => 0,
                'shipping_charge' => 0,
                'round_off' => 0,
                'total_amount' => 154245,
                'amount_paid' => 154245,
                'paid_amount' => 154245,
                'is_pos' => false,
                'is_stock_reserved' => false,
                'is_stock_deducted' => false,
                'is_accounting_posted' => false,
                'created_by_user_id' => $adminUser->id,
                'posted_at' => $docDate,
                'notes' => 'This invoice is issued in accordance with Section 17 of the Finance Act, 2083.',
            ]);

            // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Line Items ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
            $lineDefs = [
                ['idx' => 0, 'qty' => 1, 'rate' => 70000, 'amt' => 70000],
                ['idx' => 1, 'qty' => 1, 'rate' => 45000, 'amt' => 45000],
                ['idx' => 2, 'qty' => 1, 'rate' => 12000, 'amt' => 12000],
                ['idx' => 3, 'qty' => 1, 'rate' => 9500, 'amt' => 9500],
            ];

            foreach ($lineDefs as $i => $line) {
                $itemId = $itemIds[$line['idx']];
                SalesDocumentItem::create([
                    'sales_document_id' => $document->id,
                    'line_no' => $i + 1,
                    'item_id' => $itemId,
                    'item_unit_id' => $itemUnitByItemId[$itemId] ?? null,
                    'description' => $itemDefs[$line['idx']]['desc'],
                    'quantity' => $line['qty'],
                    'unit_price' => $line['rate'],
                    'discount_amount' => 0,
                    'net_amount' => $line['amt'],
                    'quantity_delivered' => $line['qty'],
                    'quantity_invoiced' => $line['qty'],
                    'status' => 'delivered',
                ]);
            }

            // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Payment ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
            SalesPayment::create([
                'sales_document_id' => $document->id,
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'fiscal_year_id' => $fiscalYearId,
                'payment_number' => 'PMT-082/83-00368',
                'payment_date' => $docDate,
                'payment_type' => 'cash',
                'amount' => 154245,
                'tender_amount' => 154245,
                'change_due' => 0,
                'payment_status' => SalesPayment::STATUS_COMPLETED,
                'created_by_user_id' => $adminUser->id,
            ]);
        });
    }

    private function ensureCompanyInfo(int $companyId): void
    {
        Company::where('id', $companyId)->update([
            'name' => 'Manjushree Polyclinic Pvt. Ltd.',
            'address_line_1' => 'Dharan-08',
            'city' => 'Dharan',
            'state' => 'Koshi Province',
            'country' => 'Nepal',
            'pincode' => '56700',
            'phone_number' => '025-521234',
            'email' => 'info@manjushreepolyclinic.com.np',
            'tax_number' => '602145897',
            'tin' => '602145897',
        ]);
    }

    private function ensureVatEnabled(int $companyId): void
    {
        if (! Schema::hasTable('tax_settings')) {
            return;
        }

        DB::table('tax_settings')->updateOrInsert(
            ['company_id' => $companyId],
            [
                'enable_vat' => true,
                'tin' => '602145897',
                'default_tax_rate_1' => 13,
                'default_tax_rate_2' => 0,
                'additional_tax_caption' => 'Additional Tax',
                'is_active' => true,
            ]
        );

        Company::where('id', $companyId)->update([
            'tax_number' => '602145897',
            'tin' => '602145897',
        ]);
    }

    private function accountGroupId(int $companyId, string $name): ?int
    {
        if (! Schema::hasTable('account_groups')) {
            return null;
        }

        $row = DB::table('account_groups')
            ->where('company_id', $companyId)
            ->where('name', $name)
            ->first(['id']);

        return $row ? (int) $row->id : null;
    }
}
