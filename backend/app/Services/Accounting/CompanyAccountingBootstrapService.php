<?php

namespace App\Services\Accounting;

use App\Models\Company;
use App\Support\Sales\SalesDocumentDefaults;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\NumberingType;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Masters\Services\DocumentTemplateSetupService;
use Ibiz\Modules\Masters\Support\Numbering\NumberingRegistry;
use Ibiz\Modules\Parties\Models\PartyProfile;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Throwable;

class CompanyAccountingBootstrapService
{
    /**
     * Tables that live in the tenant tier (ibiz_<tenant_id>). Every other table
     * this service touches lives in the per-company database, which has no
     * company_id column because the database itself is the isolation boundary.
     *
     * @var array<int, string>
     */
    protected const TENANT_TIER_TABLES = ['accounts', 'account_groups'];

    public function __construct(
        protected SalesDocumentDefaults $salesDocumentDefaults,
        protected DocumentTemplateSetupService $documentTemplateSetupService,
    ) {}

    public function ensureForCompany(Company $company, ?Branch $branch = null, ?FiscalYear $fiscalYear = null): array
    {
        return $this->transactionAcrossTiers(function () use ($company, $branch, $fiscalYear): array {
            return $this->withoutTenantScope(function () use ($company, $branch, $fiscalYear): array {
                $result = $this->emptyResult();

                $this->mergeResult($result, $this->ensureAccountGroups($company));
                $accounts = $this->ensureAccountsAndCompanyBridges($company);
                $this->mergeResult($result, $accounts);
                $this->mergeResult($result, $this->ensurePaymentMethodMappings($company));
                $this->mergeResult($result, $this->ensureTaxCategories($company));
                $this->mergeResult($result, $this->ensureBillSundries($company, $branch));
                $this->mergeResult($result, $this->ensureWalkInCustomer($company, $branch));
                $this->mergeResult($result, $this->ensureDocumentTypesTemplatesAndSequences($company, $branch, $fiscalYear));

                $result['status'] = $this->statusFor($result);

                return $result;
            });
        });
    }

    /**
     * Run the bootstrap atomically across both tiers it writes to.
     *
     * Account groups and accounts live in the tenant database while company
     * accounts, party profiles and document defaults live in the company
     * database. DB::transaction() only wraps the default (tenant) connection, so
     * a failure part-way through would roll back the tenant rows and leave the
     * company rows committed - leaving orphaned accounts that then collide with
     * the unique company_accounts.code index on the next run.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    protected function transactionAcrossTiers(callable $callback): mixed
    {
        $connections = collect([
            Account::withoutGlobalScope('tenant_filter')->getConnection(),
            CompanyAccount::withoutGlobalScope('tenant_filter')->getConnection(),
        ])->unique(fn (ConnectionInterface $connection): string => (string) $connection->getName())->values();

        $begun = [];

        try {
            foreach ($connections as $connection) {
                $connection->beginTransaction();
                $begun[] = $connection;
            }

            $result = $callback();
        } catch (Throwable $throwable) {
            // Roll back in reverse order and only the connections that actually
            // opened a transaction, so a failure to begin the second connection
            // cannot leave the first one holding a lock.
            foreach (array_reverse($begun) as $connection) {
                $connection->rollBack();
            }

            throw $throwable;
        }

        foreach ($connections as $connection) {
            $connection->commit();
        }

        return $result;
    }

    public function ensureAccountGroups(Company $company): array
    {
        $result = $this->emptyResult('account_groups');
        if (! $this->hasTable('account_groups')) {
            $this->record($result, 'skipped', 'account_groups', 'Account groups table is unavailable.');

            return $result;
        }

        $groupsByKey = [];
        foreach ($this->accountGroupDefinitions() as $definition) {
            $parent = null;
            if (($definition['parent'] ?? null) !== null) {
                $parent = $groupsByKey[$definition['parent']] ?? $this->findAccountGroup($company, $definition['parent']);
            }

            $group = $this->ensureAccountGroup($company, $definition, $parent, $result);
            $groupsByKey[$definition['key']] = $group;
        }

        return $result;
    }

    public function ensureAccountsAndCompanyBridges(Company $company): array
    {
        $result = $this->emptyResult('accounts');

        $accountsTableReady = $this->hasTable('accounts');
        $bridgesTableReady = $this->hasTable('company_accounts');

        if (! $accountsTableReady || ! $bridgesTableReady) {
            $this->record($result, 'skipped', 'accounts', 'Accounts or company_accounts table is unavailable.');

            return $result;
        }

        foreach ($this->accountDefinitions() as $definition) {
            $group = $this->findAccountGroup($company, (string) $definition['group']);
            $this->ensureCompanyAccount($company, $definition, $group, $result);
        }

        return $result;
    }

    public function ensurePaymentMethodMappings(Company $company): array
    {
        $result = $this->emptyResult('payment_methods');
        if (! $this->hasTable('payment_methods')) {
            $this->record($result, 'skipped', 'payment_methods', 'Payment methods table is unavailable.');

            return $result;
        }

        $cashAccountId = $this->companyAccountId($company, ['Cash Account', 'Cash', 'Cash in Hand']);
        $bankAccountId = $this->companyAccountId($company, ['Bank Account', 'Bank', 'Bank Accounts']);

        foreach ($this->paymentMethodDefinitions() as $definition) {
            $accountId = match ($definition['category']) {
                PaymentMethod::CATEGORY_CASH => $cashAccountId,
                PaymentMethod::CATEGORY_CARD,
                PaymentMethod::CATEGORY_BANK,
                PaymentMethod::CATEGORY_ONLINE => $bankAccountId,
                default => null,
            };

            $scope = $this->filterScope('payment_methods', ['company_id' => $company->id, 'code' => $definition['code']]);
            $existing = PaymentMethod::withoutGlobalScope('tenant_filter')->where($scope)->first();
            $payload = $this->filterColumns('payment_methods', [
                'company_id' => $company->id,
                'name' => $definition['name'],
                'code' => $definition['code'],
                'category' => $definition['category'],
                'account_id' => $accountId,
                'is_system' => true,
                'is_active' => true,
            ]);

            if ($existing) {
                $existing->fill($payload);
                $existing->save();
                $this->recordModel($result, 'existing', 'payment_method', $existing, $definition['name']);

                continue;
            }

            $method = PaymentMethod::withoutGlobalScope('tenant_filter')->create($payload);
            $this->recordModel($result, 'created', 'payment_method', $method, $definition['name']);
        }

        return $result;
    }

    public function ensureTaxCategories(Company $company): array
    {
        $result = $this->emptyResult('tax_categories');
        if (! $this->hasTable('tax_categories')) {
            $this->record($result, 'skipped', 'tax_categories', 'Tax categories table is unavailable.');

            return $result;
        }

        foreach ($this->taxCategoryDefinitions() as $definition) {
            $scope = $this->filterScope('tax_categories', ['company_id' => $company->id, 'name' => $definition['name']]);
            $existing = TaxCategory::withoutGlobalScope('tenant_filter')->where($scope)->first();
            $payload = $this->filterColumns('tax_categories', array_merge($scope, [
                'type' => $definition['type'],
                'rate_local' => $definition['rate_local'],
                'rate_imp_exp' => $definition['rate_imp_exp'],
                'zero_tax_type' => $definition['zero_tax_type'],
                'tax_on_mrp' => false,
                'mrp_tax_rate' => 0,
                'tax_on_mrp_type' => 'exclusive',
                'service_tax_rate' => $definition['service_tax_rate'],
                'is_active' => true,
                'is_default' => $definition['is_default'] ?? false,
            ]));

            if ($existing) {
                $existing->fill($payload);
                $existing->save();
                $this->recordModel($result, 'existing', 'tax_category', $existing, $definition['name']);

                continue;
            }

            $category = TaxCategory::withoutGlobalScope('tenant_filter')->create($payload);
            $this->recordModel($result, 'created', 'tax_category', $category, $definition['name']);
        }

        return $result;
    }

    public function ensureBillSundries(Company $company, ?Branch $branch = null): array
    {
        $result = $this->emptyResult('bill_sundries');
        if (! $this->hasTable('bill_sundries')) {
            $this->record($result, 'skipped', 'bill_sundries', 'Bill sundries table is unavailable.');

            return $result;
        }

        $accounts = [
            'round' => $this->companyAccountId($company, ['Round Off Account', 'Round Off', 'Rounded Off']),
            'discount' => $this->companyAccountId($company, ['Sales Discount Account', 'Purchase Discount Account', 'Discount']),
            'freight' => $this->companyAccountId($company, ['Freight / Transport Account', 'Freight', 'Freight & Transport']),
            'output_vat' => $this->companyAccountId($company, ['Output VAT Account', 'Output VAT', 'Output VAT / VAT Payable']),
            'input_vat' => $this->companyAccountId($company, ['Input VAT Account', 'Input VAT', 'Input VAT / VAT Receivable']),
        ];

        foreach ($this->billSundryDefinitions() as $definition) {
            $scope = $this->billSundryScope($company, $branch, $definition['label']);
            $existing = $this->findBillSundry($scope, $definition['label']);
            $payload = $this->filterColumns('bill_sundries', array_merge($scope, [
                'name' => $definition['label'],
                'alias' => $definition['label'],
                'print_name' => $definition['label'],
                'code' => $definition['code'],
                'type' => $definition['nature'],
                'sundry_type' => $definition['type'],
                'value_type' => $definition['calc_type'] === 'percentage' ? 'percentage' : 'fixed',
                'value' => $definition['rate'],
                'calculation_base' => $definition['apply_on'],
                'affect_type' => $definition['nature'] === 'addition' ? 'increase_bill' : 'decrease_bill',
                'taxable_effect' => null,
                'account_id' => $accounts[$definition['account']] ?? null,
                'payable_account_id' => $definition['account'] === 'output_vat' ? $accounts['output_vat'] : null,
                'receivable_account_id' => $definition['account'] === 'input_vat' ? $accounts['input_vat'] : null,
                'apply_on_sales' => $definition['sales'],
                'apply_on_purchase' => $definition['purchase'],
                'auto_apply' => false,
                'allow_manual_edit' => true,
                'show_on_invoice' => true,
                'print_order' => $definition['sort_order'],
                'is_system' => true,
                'is_default' => $definition['is_default'],
                'is_active' => true,
                'label' => $definition['label'],
                'calc_type' => $definition['calc_type'],
                'apply_on' => $definition['apply_on'],
                'nature' => $definition['nature'],
                'rate' => $definition['rate'],
                'amount' => 0,
                'affects_tax_summary' => false,
                'sort_order' => $definition['sort_order'],
            ]));

            if ($existing) {
                $existing->fill($payload);
                $existing->save();
                $this->recordModel($result, 'existing', 'bill_sundry', $existing, $definition['label']);

                continue;
            }

            $billSundry = BillSundry::withoutGlobalScope('tenant_filter')->create($payload);
            $this->recordModel($result, 'created', 'bill_sundry', $billSundry, $definition['label']);
        }

        return $result;
    }

    public function ensureDocumentTypesTemplatesAndSequences(Company $company, ?Branch $branch = null, ?FiscalYear $fiscalYear = null): array
    {
        $result = $this->emptyResult('documents');

        $this->mergeResult($result, $this->ensureVoucherTypes($company));
        $this->mergeResult($result, $this->ensurePurchaseTypes($company));

        if ($this->hasTable('sales_document_types')) {
            $before = SalesDocumentType::withoutGlobalScope('tenant_filter')->count();
            $this->salesDocumentDefaults->ensureForCompany((int) $company->id);
            $after = SalesDocumentType::withoutGlobalScope('tenant_filter')->count();
            $this->record($result, $after > $before ? 'created' : 'existing', 'sales_document_types', 'Sales/POS document types ensured.');
        } else {
            $this->record($result, 'skipped', 'sales_document_types', 'Sales document types table is unavailable.');
        }

        if ($this->hasTable('document_templates')) {
            $existingCount = DocumentTemplate::withoutGlobalScope('tenant_filter')->count();

            if ($existingCount === 0) {
                $templateResult = $this->documentTemplateSetupService->ensureDefaultTemplatesForCompany();
                $this->record($result, 'created', 'document_templates', 'Default document templates created via bootstrap.');
            } else {
                $this->documentTemplateSetupService->ensureDefaultVoucherTemplatesForCompany();
                $this->documentTemplateSetupService->ensureDefaultSalesTemplatesForCompany();
                $this->record($result, 'existing', 'document_templates', 'Document templates already exist. Unlinked types linked.');
            }
        } else {
            $this->record($result, 'skipped', 'document_templates', 'Document templates table is unavailable.');
        }

        if (! $branch || ! $fiscalYear) {
            $this->record($result, 'skipped', 'document_number_sequences', 'Branch and fiscal year are required for branch/fiscal-year document sequences.');

            return $result;
        }

        $this->mergeResult($result, $this->ensureDocumentSequences($company, $branch, $fiscalYear));

        return $result;
    }

    public function ensureWalkInCustomer(Company $company, ?Branch $branch = null): array
    {
        $result = $this->emptyResult('party_profiles');
        if (! $this->hasTable('party_profiles')) {
            $this->record($result, 'skipped', 'walk_in_customer', 'Party profiles table is unavailable.');

            return $result;
        }

        $group = $this->findAccountGroup($company, 'sundry_debtors');
        $definition = [
            'name' => 'Walk-in Customer',
            'code' => 'WALK-IN-CUSTOMER',
            'alias' => 'Walk-in Customer',
            'balance' => 'D',
            'group' => 'sundry_debtors',
            'party_account' => true,
        ];

        // Resolve the account/bridge first so an existing bridge left dangling by
        // a partially committed run gets repaired before the profile is touched.
        $bridge = $this->ensureCompanyAccount($company, $definition, $group, $result);

        $existing = PartyProfile::withoutGlobalScope('tenant_filter')
            ->where('company_account_id', $bridge->id)
            ->where('is_customer', true)
            ->first();

        if ($existing) {
            $existing->forceFill($this->filterColumns('party_profiles', [
                'is_active' => true,
                'is_customer' => true,
                'party_type' => 'customer',
            ]))->save();
            $this->recordModel($result, 'existing', 'party_profile', $existing, 'Walk-in Customer');

            return $result;
        }

        $profile = PartyProfile::withoutGlobalScope('tenant_filter')->create($this->filterColumns('party_profiles', [
            'company_account_id' => $bridge->id,
            'party_type' => 'customer',
            'is_customer' => true,
            'is_supplier' => false,
            'billing_address' => $company->address_line_1,
            'mobile' => $company->phone_number,
            'credit_limit' => 0,
            'credit_days' => 0,
            'opening_due' => 0,
            'tax_exempt' => false,
            'is_active' => true,
        ]));

        $this->recordModel($result, 'created', 'party_profile', $profile, 'Walk-in Customer');

        return $result;
    }

    protected function ensureAccountGroup(Company $company, array $definition, ?AccountGroup $parent, array &$result): AccountGroup
    {
        $existing = $this->findAccountGroup($company, (string) $definition['key'])
            ?? $this->findAccountGroup($company, (string) $definition['name']);

        $payload = $this->filterColumns('account_groups', [
            'name' => $definition['name'],
            'alias' => $definition['name'],
            'code' => $definition['code'],
            'description' => 'Default company accounting setup',
            'group_nature' => $definition['nature'],
            'normal_balance_type' => $definition['balance'],
            'parent_id' => $parent?->id,
            'display_order' => $definition['order'],
            'is_system' => true,
            'is_default' => true,
        ]);

        if ($existing) {
            if (method_exists($existing, 'trashed') && $existing->trashed()) {
                $existing->restore();
            }

            // Stale paths from a previous failed bootstrap can make the
            // circular-reference check fail.  Clear the path before applying
            // the new parent so the check is skipped (path === null).
            // After save we re-compute the correct path and depth.
            $existing->path = null;
            $existing->saveQuietly();

            $existing->fill($payload);
            $existing->save();

            // Recalculate path now that the parent is set correctly
            $existing->path = $parent
                ? $parent->path.$existing->id.'/'
                : '/'.$existing->id.'/';
            $existing->depth = $parent ? $parent->depth + 1 : 0;
            $existing->saveQuietly();

            $this->recordModel($result, 'existing', 'account_group', $existing, (string) $definition['name']);

            return $existing->fresh();
        }

        $group = AccountGroup::withoutGlobalScope('tenant_filter')->create($payload);
        $this->recordModel($result, 'created', 'account_group', $group, (string) $definition['name']);

        return $group;
    }

    protected function ensureCompanyAccount(Company $company, array $definition, ?AccountGroup $group, array &$result): CompanyAccount
    {
        // Account lives in the tenant DB while CompanyAccount lives in the
        // company DB, so we cannot join across the two connections. Resolve
        // the matching Account first, then match the bridge locally.
        $account = Account::withoutGlobalScope('tenant_filter')
            ->where(function ($query) use ($definition) {
                $query->where('code', $definition['code'])
                    ->orWhere('name', $definition['name']);
            })
            ->first();

        $existingBridge = CompanyAccount::withoutGlobalScope('tenant_filter')
            ->where(function ($query) use ($definition, $account) {
                $query->where('code', $definition['code'])
                    ->orWhere('alias', $definition['alias'] ?? $definition['name']);
                if ($account !== null) {
                    $query->orWhere('account_id', $account->id);
                }
            })
            ->first();

        if ($existingBridge) {
            // A bridge left over from a partially committed run can point at a
            // tenant-tier account that never landed. Recreate it rather than
            // leaving the company ledger row dangling.
            if (! $account && ! $existingBridge->account) {
                $account = $this->createAccountForCompany($company, $definition, $group);
            }

            $bridgePayload = $this->filterColumns('company_accounts', [
                'code' => $definition['code'],
                'alias' => $definition['alias'] ?? $definition['name'],
                'is_active' => true,
            ]);

            if ($account && (int) $existingBridge->account_id !== (int) $account->id) {
                $bridgePayload['account_id'] = $account->id;
            }

            $existingBridge->fill($bridgePayload)->save();

            if ($existingBridge->account && ! $existingBridge->account->is_active) {
                $existingBridge->account->forceFill(['is_active' => true])->save();
            }

            $this->recordModel($result, 'existing', 'company_account', $existingBridge, (string) $definition['name']);

            return $existingBridge;
        }

        $account = $account
            ?? $this->findReusableAccount($company, $definition, $group)
            ?? $this->createAccountForCompany($company, $definition, $group);

        return $this->ensureBridge($company, $account, $definition, $result);
    }

    protected function ensureBridge(Company $company, Account $account, array $definition, array &$result): CompanyAccount
    {
        $attributes = $this->filterColumns('company_accounts', [
            'code' => $definition['code'],
            'alias' => $definition['alias'] ?? $definition['name'],
            'is_active' => true,
        ]);

        // company_accounts.code is unique, so matching on account_id alone would
        // attempt an insert and trip the unique index whenever a previous run left
        // a bridge for the same code under a different account.
        $bridge = CompanyAccount::withoutGlobalScope('tenant_filter')
            ->where(function ($query) use ($account, $definition): void {
                $query->where('account_id', $account->id)
                    ->orWhere('code', $definition['code'])
                    ->orWhere('alias', $definition['alias'] ?? $definition['name']);
            })
            ->first();

        if ($bridge) {
            $bridge->fill($attributes + ['account_id' => $account->id])->save();
            $this->recordModel($result, 'existing', 'company_account', $bridge, (string) $definition['name']);

            return $bridge;
        }

        $bridge = CompanyAccount::withoutGlobalScope('tenant_filter')->create(
            $this->filterColumns('company_accounts', $attributes + ['account_id' => $account->id])
        );

        $this->recordModel($result, 'created', 'company_account', $bridge, (string) $definition['name']);

        return $bridge;
    }

    protected function createAccountForCompany(Company $company, array $definition, ?AccountGroup $group): Account
    {
        return Account::withoutGlobalScope('tenant_filter')->create($this->filterColumns('accounts', [
            'name' => $definition['name'],
            'code' => $definition['code'],
            'alias' => $definition['alias'] ?? $definition['name'],
            'print_name' => $definition['name'],
            'account_group_id' => $group?->id,
            'is_system' => ! ((bool) ($definition['party_account'] ?? false)),
            'is_active' => true,
            'default_balance_type' => $definition['balance'],
            'notes' => 'Default company accounting setup',
        ]));
    }

    /**
     * Tenant-tier account ids that already back a party profile.
     *
     * This cannot be expressed as whereDoesntHave('companyAccounts.partyProfile'):
     * the relation is resolved on the company connection, but Laravel runs the
     * generated `not exists (select ... from company_accounts ...)` subquery on
     * the parent query's connection (tenant), where company_accounts does not
     * exist. Fetching the ids explicitly keeps both halves on the right tier.
     *
     * @return array<int, int>
     */
    protected function accountIdsAlreadyLinkedToParties(): array
    {
        if (! $this->hasTable('party_profiles')) {
            return [];
        }

        return CompanyAccount::withoutGlobalScope('tenant_filter')
            ->whereIn('id', function ($query): void {
                $query->select('company_account_id')
                    ->from('party_profiles')
                    ->whereNotNull('company_account_id');
            })
            ->pluck('account_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    protected function findReusableAccount(Company $company, array $definition, ?AccountGroup $group): ?Account
    {
        if (($definition['party_account'] ?? false) === true) {
            return null;
        }

        $candidate = Account::withoutGlobalScope('tenant_filter')
            ->where(function ($query) use ($definition) {
                $query->where('code', $definition['code'])
                    ->orWhere('name', $definition['name']);
            })
            ->where('is_active', true)
            ->when(
                $this->hasTable('party_profiles'),
                fn ($query) => $query->whereNotIn(
                    'id',
                    $this->accountIdsAlreadyLinkedToParties()
                )
            )
            ->with(['accountGroup', 'companyAccounts'])
            ->first();

        if (! $candidate) {
            return null;
        }

        if (! $candidate->account_group_id && $candidate->companyAccounts->isEmpty() && $group) {
            $candidate->forceFill(['account_group_id' => $group->id])->save();
        }

        return $candidate;
    }

    protected function ensureVoucherTypes(Company $company): array
    {
        $result = $this->emptyResult('voucher_types');
        if (! $this->hasTable('voucher_types')) {
            $this->record($result, 'skipped', 'voucher_types', 'Voucher types table is unavailable.');

            return $result;
        }

        foreach ($this->voucherTypeDefinitions() as $definition) {
            $scope = $this->filterScope('voucher_types', ['company_id' => $company->id, 'code' => $definition['code']]);
            $existing = VoucherType::withoutGlobalScope('tenant_filter')->where($scope)->first();
            $payload = $this->filterColumns('voucher_types', array_merge($scope, [
                'name' => $definition['name'],
                'nature' => $definition['nature'],
                'description' => $definition['name'],
                'affects_inventory' => $definition['nature'] === 'stock_adjustment' ? 'yes' : 'no',
                'affects_accounting' => 'yes',
                'default_account_id' => null,
                'numbering_method' => 'auto',
                'prefix' => $definition['code'],
                'reset_period' => 'fiscal_year',
                'is_default' => $definition['nature'] === 'journal',
                'is_system' => true,
                'is_active' => true,
            ]));

            if ($existing) {
                $existing->fill($payload);
                $existing->save();
                $this->recordModel($result, 'existing', 'voucher_type', $existing, $definition['name']);

                continue;
            }

            $type = VoucherType::withoutGlobalScope('tenant_filter')->create($payload);
            $this->recordModel($result, 'created', 'voucher_type', $type, $definition['name']);
        }

        return $result;
    }

    protected function ensurePurchaseTypes(Company $company): array
    {
        $result = $this->emptyResult('purchase_types');
        if (! $this->hasTable('purchase_types')) {
            $this->record($result, 'skipped', 'purchase_types', 'Purchase types table is unavailable.');

            return $result;
        }

        $vat13 = $this->taxCategoryId($company, 'VAT 13%');
        $nonVat = $this->taxCategoryId($company, 'Non-VAT') ?? $this->taxCategoryId($company, 'No Tax');
        $purchaseAccount = $this->companyAccountId($company, ['Purchase Account', 'Purchase', 'Local Taxable Purchase']);
        $supplierGroup = $this->findAccountGroup($company, 'sundry_creditors');

        foreach ($this->purchaseTypeDefinitions() as $definition) {
            $scope = $this->filterScope('purchase_types', ['company_id' => $company->id, 'code' => $definition['code']]);
            $existing = PurchaseType::withoutGlobalScope('tenant_filter')->where($scope)->first();
            $payload = $this->filterColumns('purchase_types', array_merge($scope, [
                'name' => $definition['name'],
                'alias' => $definition['name'],
                'print_name' => $definition['name'],
                'purchase_nature' => $definition['purchase_nature'],
                'tax_mode' => $definition['tax_mode'],
                'default_tax_category_id' => $definition['tax_mode'] === 'taxable' ? $vat13 : $nonVat,
                'default_account_id' => $purchaseAccount,
                'supplier_account_group_id' => $supplierGroup?->id,
                'inventory_effect' => true,
                'accounting_effect' => false,
                'bill_sundry_enabled' => true,
                'tds_applicable' => false,
                'excise_applicable' => false,
                'vat_claimable' => $definition['tax_mode'] === 'taxable',
                'reverse_charge_applicable' => false,
                'allow_item_entry' => true,
                'allow_service_entry' => false,
                'allow_expense_entry' => false,
                'require_supplier_invoice_no' => false,
                'require_customs_document' => false,
                'require_pan_vat_no' => false,
                'affect_costing' => true,
                'is_default' => $definition['is_default'],
                'is_system' => true,
                'is_active' => true,
                'description' => 'Default purchase order type. Purchase order does not post accounting by itself.',
            ]));

            if ($existing) {
                $existing->fill($payload);
                $existing->save();
                $this->recordModel($result, 'existing', 'purchase_type', $existing, $definition['name']);

                continue;
            }

            $type = PurchaseType::withoutGlobalScope('tenant_filter')->create($payload);
            $this->recordModel($result, 'created', 'purchase_type', $type, $definition['name']);
        }

        return $result;
    }

    /**
     * Sync the numbering type catalog from module manifests.
     *
     * Sequences themselves are provisioned lazily by DocumentNumberService on
     * first allocation (per branch/terminal/fiscal year), so provisioning only
     * has to make sure the catalog exists.
     */
    protected function ensureDocumentSequences(Company $company, Branch $branch, FiscalYear $fiscalYear): array
    {
        $result = $this->emptyResult('numbering_types');
        if (! $this->hasTable('numbering_types')) {
            $this->record($result, 'skipped', 'numbering_types', 'Numbering type catalog is unavailable.');

            return $result;
        }

        $created = 0;
        $existing = 0;

        foreach ((new NumberingRegistry)->definitions() as $definition) {
            // The catalog lives in the company database. Pin the connection
            // explicitly: this runs from provisioning/company-setup paths where
            // config('tenant.company_id') may not be set yet, in which case
            // CompanyScoped would fall back to the tenant connection.
            $type = NumberingType::on('company')->updateOrCreate(
                ['key' => $definition['key']],
                [
                    'label' => $definition['label'],
                    'module_key' => $definition['module_key'],
                    'model' => $definition['model'],
                    'scopes' => $definition['scopes'],
                    'series' => $definition['series'],
                    'required' => (bool) $definition['required'],
                    'default_format' => $definition['default_format'],
                    'default_padding' => (int) $definition['default_padding'],
                    'reset_period' => $definition['reset_period'],
                    'is_active' => (bool) ($definition['is_active'] ?? true),
                ]
            );

            $type->wasRecentlyCreated ? $created++ : $existing++;
        }

        $this->record($result, 'created', 'numbering_types', "{$created} numbering types created, {$existing} already present.");

        return $result;
    }

    protected function findAccountGroup(Company $company, string $keyOrName): ?AccountGroup
    {
        $definition = collect($this->accountGroupDefinitions())->firstWhere('key', $keyOrName);
        $name = $definition['name'] ?? $keyOrName;
        $code = $definition['code'] ?? $this->codeFor($keyOrName);

        return AccountGroup::withoutGlobalScope('tenant_filter')
            ->withTrashed()
            ->where(function ($query) use ($name, $code) {
                $query->where('name', $name)
                    ->orWhere('alias', $name)
                    ->orWhere('code', $code);
            })
            ->first();
    }

    protected function companyAccountId(Company $company, array $names): ?int
    {
        $codes = array_map(fn (string $name) => $this->codeFor($name), $names);

        // Account lives in the tenant DB while CompanyAccount lives in the
        // company DB, so resolve the shared Account first, then match the
        // local bridge by account_id (no cross-database join).
        $account = Account::withoutGlobalScope('tenant_filter')
            ->where('is_active', true)
            ->where(function ($query) use ($names, $codes) {
                foreach ($names as $name) {
                    $query->orWhere('name', $name)->orWhere('alias', $name);
                }
                foreach ($codes as $code) {
                    $query->orWhere('code', $code);
                }
            })
            ->first();

        if ($account === null) {
            return null;
        }

        $bridge = CompanyAccount::withoutGlobalScope('tenant_filter')
            ->where('account_id', $account->id)
            ->where('is_active', true)
            ->first();

        return $bridge?->account_id ? (int) $bridge->account_id : null;
    }

    protected function taxCategoryId(Company $company, string $name): ?int
    {
        $category = TaxCategory::withoutGlobalScope('tenant_filter')
            ->where($this->filterScope('tax_categories', ['company_id' => $company->id]))
            ->where('name', $name)
            ->first();

        return $category?->id ? (int) $category->id : null;
    }

    protected function billSundryScope(Company $company, ?Branch $branch, string $label): array
    {
        return $this->filterColumns('bill_sundries', [
            'company_id' => $company->id,
            'branch_id' => $branch?->id,
            'label' => $label,
        ]);
    }

    protected function findBillSundry(array $scope, string $label): ?BillSundry
    {
        $query = BillSundry::withoutGlobalScope('tenant_filter');
        foreach ($scope as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        if (! array_key_exists('label', $scope) && $this->hasColumn('bill_sundries', 'label')) {
            $query->where('label', $label);
        } elseif ($this->hasColumn('bill_sundries', 'name')) {
            $query->where('name', $label);
        }

        return $query->first();
    }

    protected function withoutTenantScope(callable $callback): mixed
    {
        $previousScopeDisabled = config('tenant.scope_disabled');
        config(['tenant.scope_disabled' => true]);

        try {
            return $callback();
        } finally {
            config(['tenant.scope_disabled' => $previousScopeDisabled]);
        }
    }

    protected function filterColumns(string $table, array $payload): array
    {
        if (! $this->hasTable($table)) {
            return [];
        }

        return collect($payload)
            ->filter(fn ($value, string $column) => $this->hasColumn($table, $column))
            ->all();
    }

    /**
     * Drop columns that do not exist on the table.
     *
     * Company-tier tables have no company_id column - the company database is the
     * isolation boundary - so a shared ['company_id' => ..., 'code' => ...] scope
     * used as a lookup would throw "Unknown column 'company_id' in 'where clause'".
     */
    protected function filterScope(string $table, array $scope): array
    {
        return $this->filterColumns($table, $scope);
    }

    /**
     * Resolve the schema builder for a table's tier. The Schema facade resolves
     * against database.default (the tenant connection), so using it to guard or
     * filter company-tier tables reports them as missing and silently discards
     * every column payload. Model-aware connections are used instead.
     */
    protected function schemaBuilderFor(string $table): ?SchemaBuilder
    {
        $model = in_array($table, self::TENANT_TIER_TABLES, true)
            ? Account::class
            : CompanyAccount::class;

        return $model::withoutGlobalScope('tenant_filter')->getConnection()->getSchemaBuilder();
    }

    protected function hasTable(string $table): bool
    {
        return $this->schemaBuilderFor($table)?->hasTable($table) ?? false;
    }

    protected function hasColumn(string $table, string $column): bool
    {
        return $this->schemaBuilderFor($table)?->hasColumn($table, $column) ?? false;
    }

    protected function codeFor(string $name): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $name));
    }

    protected function emptyResult(?string $section = null): array
    {
        return [
            'section' => $section,
            'status' => 'complete',
            'created' => [],
            'existing' => [],
            'updated' => [],
            'skipped' => [],
        ];
    }

    protected function mergeResult(array &$target, array $source): void
    {
        foreach (['created', 'existing', 'updated', 'skipped'] as $key) {
            $target[$key] = array_merge($target[$key] ?? [], $source[$key] ?? []);
        }
    }

    protected function recordModel(array &$result, string $bucket, string $type, Model $model, string $label): void
    {
        $this->record($result, $bucket, $type, $label, $model->getKey());
    }

    protected function record(array &$result, string $bucket, string $type, string $label, mixed $id = null): void
    {
        $result[$bucket][] = array_filter([
            'type' => $type,
            'id' => $id,
            'label' => $label,
        ], fn ($value) => $value !== null);
    }

    protected function statusFor(array $result): string
    {
        return count($result['skipped'] ?? []) > 0 ? 'partial' : 'complete';
    }

    protected function accountGroupDefinitions(): array
    {
        return [
            ['key' => 'assets', 'name' => 'Assets', 'code' => '1000', 'nature' => 'asset', 'balance' => 'D', 'parent' => null, 'order' => 100],
            ['key' => 'current_assets', 'name' => 'Current Assets', 'code' => '1100', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'assets', 'order' => 110],
            ['key' => 'cash_in_hand', 'name' => 'Cash in Hand', 'code' => '1110', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 111],
            ['key' => 'bank_accounts', 'name' => 'Bank Accounts', 'code' => '1120', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 112],
            ['key' => 'sundry_debtors', 'name' => 'Sundry Debtors', 'code' => '1130', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 113],
            ['key' => 'inventory_stock', 'name' => 'Inventory / Stock', 'code' => '1140', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 114],
            ['key' => 'input_vat', 'name' => 'Input VAT / VAT Receivable', 'code' => '1150', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 115],
            ['key' => 'liabilities', 'name' => 'Liabilities', 'code' => '2000', 'nature' => 'liability', 'balance' => 'C', 'parent' => null, 'order' => 200],
            ['key' => 'current_liabilities', 'name' => 'Current Liabilities', 'code' => '2100', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'liabilities', 'order' => 210],
            ['key' => 'sundry_creditors', 'name' => 'Sundry Creditors', 'code' => '2110', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 211],
            ['key' => 'duties_taxes', 'name' => 'Duties & Taxes', 'code' => '2120', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 212],
            ['key' => 'output_vat', 'name' => 'Output VAT', 'code' => '2121', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'duties_taxes', 'order' => 213],
            ['key' => 'equity', 'name' => 'Capital / Owner Equity', 'code' => '3000', 'nature' => 'equity', 'balance' => 'C', 'parent' => null, 'order' => 300],
            ['key' => 'income', 'name' => 'Income', 'code' => '4000', 'nature' => 'income', 'balance' => 'C', 'parent' => null, 'order' => 400],
            ['key' => 'sales_accounts', 'name' => 'Sales Accounts', 'code' => '4100', 'nature' => 'income', 'balance' => 'C', 'parent' => 'income', 'order' => 410],
            ['key' => 'other_income', 'name' => 'Other Income', 'code' => '4200', 'nature' => 'income', 'balance' => 'C', 'parent' => 'income', 'order' => 420],
            ['key' => 'expenses', 'name' => 'Expenses', 'code' => '5000', 'nature' => 'expense', 'balance' => 'D', 'parent' => null, 'order' => 500],
            ['key' => 'purchase_accounts', 'name' => 'Purchase Accounts', 'code' => '5100', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'expenses', 'order' => 510],
            ['key' => 'cogs', 'name' => 'Cost of Goods Sold', 'code' => '5200', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'expenses', 'order' => 520],
            ['key' => 'direct_expenses', 'name' => 'Direct Expenses', 'code' => '5300', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'expenses', 'order' => 530],
            ['key' => 'indirect_expenses', 'name' => 'Indirect Expenses', 'code' => '5400', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'expenses', 'order' => 540],
            ['key' => 'freight_transport', 'name' => 'Freight / Transport', 'code' => '5500', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 550],
            ['key' => 'discount_roundoff', 'name' => 'Discounts & Round Off', 'code' => '5600', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 560],

            // ── Additional Nepal chart-of-accounts groups (ported from v1) ──
            ['key' => 'customer_ledger', 'name' => 'Customer Ledger', 'code' => '1.1.4', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 116],
            ['key' => 'vat_refund_receivable', 'name' => 'VAT Refund Receivable', 'code' => '1.1.6', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 117],
            ['key' => 'advance_to_suppliers', 'name' => 'Advance to Suppliers', 'code' => '1.1.7', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 118],
            ['key' => 'employee_advances', 'name' => 'Employee Advances', 'code' => '1.1.8', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 119],
            ['key' => 'loans_advances', 'name' => 'Loans and Advances', 'code' => '1.1.9', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 120],
            ['key' => 'deposits', 'name' => 'Deposits', 'code' => '1.1.10', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 121],
            ['key' => 'prepaid_expenses', 'name' => 'Prepaid Expenses', 'code' => '1.1.11', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 122],
            ['key' => 'closing_stock', 'name' => 'Closing Stock', 'code' => '1.1.12', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 123],
            ['key' => 'other_current_assets', 'name' => 'Other Current Assets', 'code' => '1.1.13', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'current_assets', 'order' => 124],
            ['key' => 'fixed_assets', 'name' => 'Fixed Assets', 'code' => '1.2', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'assets', 'order' => 130],
            ['key' => 'land', 'name' => 'Land', 'code' => '1.2.1', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 131],
            ['key' => 'building', 'name' => 'Building', 'code' => '1.2.2', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 132],
            ['key' => 'furniture_fixtures', 'name' => 'Furniture and Fixtures', 'code' => '1.2.3', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 133],
            ['key' => 'computer_equipment', 'name' => 'Computer and Equipment', 'code' => '1.2.4', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 134],
            ['key' => 'vehicles', 'name' => 'Vehicles', 'code' => '1.2.5', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 135],
            ['key' => 'plant_machinery', 'name' => 'Plant and Machinery', 'code' => '1.2.6', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 136],
            ['key' => 'office_equipment', 'name' => 'Office Equipment', 'code' => '1.2.7', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'fixed_assets', 'order' => 137],
            ['key' => 'accumulated_depreciation', 'name' => 'Accumulated Depreciation', 'code' => '1.2.8', 'nature' => 'asset', 'balance' => 'C', 'parent' => 'fixed_assets', 'order' => 138],
            ['key' => 'investments', 'name' => 'Investments', 'code' => '1.3', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'assets', 'order' => 140],
            ['key' => 'non_current_assets', 'name' => 'Non Current Assets', 'code' => '1.4', 'nature' => 'asset', 'balance' => 'D', 'parent' => 'assets', 'order' => 141],

            ['key' => 'supplier_ledger', 'name' => 'Supplier Ledger', 'code' => '2.1.2', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 214],
            ['key' => 'vat_payable_ird', 'name' => 'VAT Payable to IRD', 'code' => '2.1.4', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'duties_taxes', 'order' => 215],
            ['key' => 'tds_payable', 'name' => 'TDS Payable', 'code' => '2.1.5', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'duties_taxes', 'order' => 216],
            ['key' => 'excise_duty_payable', 'name' => 'Excise Duty Payable', 'code' => '2.1.6', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'duties_taxes', 'order' => 217],
            ['key' => 'salary_payable', 'name' => 'Salary Payable', 'code' => '2.1.7', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 218],
            ['key' => 'wages_payable', 'name' => 'Wages Payable', 'code' => '2.1.8', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 219],
            ['key' => 'rent_payable', 'name' => 'Rent Payable', 'code' => '2.1.9', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 220],
            ['key' => 'audit_fee_payable', 'name' => 'Audit Fee Payable', 'code' => '2.1.10', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 221],
            ['key' => 'electricity_payable', 'name' => 'Electricity Payable', 'code' => '2.1.11', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 222],
            ['key' => 'telephone_payable', 'name' => 'Telephone Payable', 'code' => '2.1.12', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 223],
            ['key' => 'commission_payable', 'name' => 'Commission Payable', 'code' => '2.1.13', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 224],
            ['key' => 'service_charge_payable', 'name' => 'Service Charge Payable', 'code' => '2.1.14', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 225],
            ['key' => 'advance_from_customers', 'name' => 'Advance from Customers', 'code' => '2.1.15', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 226],
            ['key' => 'duties_taxes_payable', 'name' => 'Duties and Taxes Payable', 'code' => '2.1.16', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 227],
            ['key' => 'other_current_liabilities', 'name' => 'Other Current Liabilities', 'code' => '2.1.17', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'current_liabilities', 'order' => 228],
            ['key' => 'loans_borrowings', 'name' => 'Loans / Borrowings', 'code' => '2.2', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'liabilities', 'order' => 230],
            ['key' => 'bank_loan', 'name' => 'Bank Loan', 'code' => '2.2.1', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'loans_borrowings', 'order' => 231],
            ['key' => 'term_loan', 'name' => 'Term Loan', 'code' => '2.2.2', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'loans_borrowings', 'order' => 232],
            ['key' => 'vehicle_loan', 'name' => 'Vehicle Loan', 'code' => '2.2.3', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'loans_borrowings', 'order' => 233],
            ['key' => 'partner_loan', 'name' => 'Partner Loan', 'code' => '2.2.4', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'loans_borrowings', 'order' => 234],
            ['key' => 'other_loans', 'name' => 'Other Loans', 'code' => '2.2.5', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'loans_borrowings', 'order' => 235],
            ['key' => 'non_current_liabilities', 'name' => 'Non Current Liabilities', 'code' => '2.3', 'nature' => 'liability', 'balance' => 'C', 'parent' => 'liabilities', 'order' => 236],
            ['key' => 'owner_capital', 'name' => 'Owner Capital', 'code' => '3.1', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 310],
            ['key' => 'partner_capital', 'name' => 'Partner Capital', 'code' => '3.2', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 311],
            ['key' => 'share_capital', 'name' => 'Share Capital', 'code' => '3.3', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 312],
            ['key' => 'retained_earnings', 'name' => 'Retained Earnings', 'code' => '3.4', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 313],
            ['key' => 'drawings', 'name' => 'Drawings', 'code' => '3.5', 'nature' => 'equity', 'balance' => 'D', 'parent' => 'equity', 'order' => 314],
            ['key' => 'profit_loss_account', 'name' => 'Profit and Loss Account', 'code' => '3.6', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 315],
            ['key' => 'opening_balance_adjustment', 'name' => 'Opening Balance Adjustment', 'code' => '3.7', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 316],
            ['key' => 'reserve_surplus', 'name' => 'Reserve and Surplus', 'code' => '3.8', 'nature' => 'equity', 'balance' => 'C', 'parent' => 'equity', 'order' => 317],

            ['key' => 'local_taxable_sales', 'name' => 'Local Taxable Sales', 'code' => '4.1.1', 'nature' => 'income', 'balance' => 'C', 'parent' => 'sales_accounts', 'order' => 412],
            ['key' => 'local_non_vat_sales', 'name' => 'Local Non VAT Sales', 'code' => '4.1.2', 'nature' => 'income', 'balance' => 'C', 'parent' => 'sales_accounts', 'order' => 413],
            ['key' => 'exempt_sales', 'name' => 'Exempt Sales', 'code' => '4.1.3', 'nature' => 'income', 'balance' => 'C', 'parent' => 'sales_accounts', 'order' => 414],
            ['key' => 'zero_rated_sales', 'name' => 'Zero Rated Sales', 'code' => '4.1.4', 'nature' => 'income', 'balance' => 'C', 'parent' => 'sales_accounts', 'order' => 415],
            ['key' => 'export_sales', 'name' => 'Export Sales', 'code' => '4.1.5', 'nature' => 'income', 'balance' => 'C', 'parent' => 'sales_accounts', 'order' => 416],
            ['key' => 'service_sales', 'name' => 'Service Sales', 'code' => '4.1.6', 'nature' => 'income', 'balance' => 'C', 'parent' => 'sales_accounts', 'order' => 417],
            ['key' => 'direct_income', 'name' => 'Direct Income', 'code' => '4.2', 'nature' => 'income', 'balance' => 'C', 'parent' => 'income', 'order' => 420],
            ['key' => 'freight_income', 'name' => 'Freight Income', 'code' => '4.2.1', 'nature' => 'income', 'balance' => 'C', 'parent' => 'direct_income', 'order' => 421],
            ['key' => 'commission_income', 'name' => 'Commission Income', 'code' => '4.2.2', 'nature' => 'income', 'balance' => 'C', 'parent' => 'direct_income', 'order' => 422],
            ['key' => 'service_charge_income', 'name' => 'Service Charge Income', 'code' => '4.2.3', 'nature' => 'income', 'balance' => 'C', 'parent' => 'direct_income', 'order' => 423],
            ['key' => 'other_direct_income', 'name' => 'Other Direct Income', 'code' => '4.2.4', 'nature' => 'income', 'balance' => 'C', 'parent' => 'direct_income', 'order' => 424],
            ['key' => 'interest_income', 'name' => 'Interest Income', 'code' => '4.3.1', 'nature' => 'income', 'balance' => 'C', 'parent' => 'other_income', 'order' => 432],
            ['key' => 'discount_received', 'name' => 'Discount Received', 'code' => '4.3.2', 'nature' => 'income', 'balance' => 'C', 'parent' => 'other_income', 'order' => 433],
            ['key' => 'gain_sale_assets', 'name' => 'Gain on Sale of Assets', 'code' => '4.3.3', 'nature' => 'income', 'balance' => 'C', 'parent' => 'other_income', 'order' => 434],
            ['key' => 'fx_gain', 'name' => 'Foreign Exchange Gain', 'code' => '4.3.4', 'nature' => 'income', 'balance' => 'C', 'parent' => 'other_income', 'order' => 435],
            ['key' => 'misc_income', 'name' => 'Miscellaneous Income', 'code' => '4.3.5', 'nature' => 'income', 'balance' => 'C', 'parent' => 'other_income', 'order' => 436],

            ['key' => 'local_taxable_purchase', 'name' => 'Local Taxable Purchase', 'code' => '5.1.1', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 512],
            ['key' => 'local_non_vat_purchase', 'name' => 'Local Non VAT Purchase', 'code' => '5.1.2', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 513],
            ['key' => 'exempt_purchase', 'name' => 'Exempt Purchase', 'code' => '5.1.3', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 514],
            ['key' => 'zero_rated_purchase', 'name' => 'Zero Rated Purchase', 'code' => '5.1.4', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 515],
            ['key' => 'import_purchase', 'name' => 'Import Purchase', 'code' => '5.1.5', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 516],
            ['key' => 'service_purchase', 'name' => 'Service Purchase', 'code' => '5.1.6', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 517],
            ['key' => 'capital_purchase', 'name' => 'Capital Purchase', 'code' => '5.1.7', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'purchase_accounts', 'order' => 518],
            ['key' => 'freight_inward', 'name' => 'Freight Inward', 'code' => '5.4.1', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 542],
            ['key' => 'carriage_inward', 'name' => 'Carriage Inward', 'code' => '5.4.2', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 543],
            ['key' => 'loading_unloading', 'name' => 'Loading and Unloading', 'code' => '5.4.3', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 544],
            ['key' => 'packing_expense', 'name' => 'Packing Expense', 'code' => '5.4.4', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 545],
            ['key' => 'customs_duty', 'name' => 'Customs Duty', 'code' => '5.4.5', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 546],
            ['key' => 'clearing_charge', 'name' => 'Clearing Charge', 'code' => '5.4.6', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 547],
            ['key' => 'import_duty', 'name' => 'Import Duty', 'code' => '5.4.7', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 548],
            ['key' => 'excise_duty_expense', 'name' => 'Excise Duty', 'code' => '5.4.8', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 549],
            ['key' => 'labour_charges', 'name' => 'Labour Charges', 'code' => '5.4.9', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 550],
            ['key' => 'manufacturing_expenses', 'name' => 'Manufacturing Expenses', 'code' => '5.4.10', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'direct_expenses', 'order' => 551],
            ['key' => 'salary_expense', 'name' => 'Salary Expense', 'code' => '5.5.1', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 552],
            ['key' => 'wages_expense', 'name' => 'Wages Expense', 'code' => '5.5.2', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 553],
            ['key' => 'rent_expense', 'name' => 'Rent Expense', 'code' => '5.5.3', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 554],
            ['key' => 'electricity_expense', 'name' => 'Electricity Expense', 'code' => '5.5.4', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 555],
            ['key' => 'telephone_internet', 'name' => 'Telephone and Internet', 'code' => '5.5.5', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 556],
            ['key' => 'office_expense', 'name' => 'Office Expense', 'code' => '5.5.6', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 557],
            ['key' => 'printing_stationery', 'name' => 'Printing and Stationery', 'code' => '5.5.7', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 558],
            ['key' => 'repair_maintenance', 'name' => 'Repair and Maintenance', 'code' => '5.5.8', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 559],
            ['key' => 'vehicle_expense', 'name' => 'Vehicle Expense', 'code' => '5.5.9', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 560],
            ['key' => 'fuel_expense', 'name' => 'Fuel Expense', 'code' => '5.5.10', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 561],
            ['key' => 'travelling_expense', 'name' => 'Travelling Expense', 'code' => '5.5.11', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 562],
            ['key' => 'advertisement_expense', 'name' => 'Advertisement Expense', 'code' => '5.5.12', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 563],
            ['key' => 'audit_fee_expense', 'name' => 'Audit Fee Expense', 'code' => '5.5.13', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 564],
            ['key' => 'legal_professional_fee', 'name' => 'Legal and Professional Fee', 'code' => '5.5.14', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 565],
            ['key' => 'bank_charges', 'name' => 'Bank Charges', 'code' => '5.5.15', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 566],
            ['key' => 'interest_expense', 'name' => 'Interest Expense', 'code' => '5.5.16', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 567],
            ['key' => 'discount_allowed', 'name' => 'Discount Allowed', 'code' => '5.5.17', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 568],
            ['key' => 'depreciation_expense', 'name' => 'Depreciation Expense', 'code' => '5.5.18', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 569],
            ['key' => 'bad_debt_expense', 'name' => 'Bad Debt Expense', 'code' => '5.5.19', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 570],
            ['key' => 'fx_loss', 'name' => 'Foreign Exchange Loss', 'code' => '5.5.20', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 571],
            ['key' => 'penalty_fine', 'name' => 'Penalty and Fine', 'code' => '5.5.21', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 572],
            ['key' => 'misc_expense', 'name' => 'Miscellaneous Expense', 'code' => '5.5.22', 'nature' => 'expense', 'balance' => 'D', 'parent' => 'indirect_expenses', 'order' => 573],
        ];
    }

    protected function accountDefinitions(): array
    {
        return [
            ['name' => 'Cash Account', 'code' => 'CASH', 'alias' => 'Cash Account', 'balance' => 'D', 'group' => 'cash_in_hand'],
            ['name' => 'Bank Account', 'code' => 'BANK', 'alias' => 'Bank Account', 'balance' => 'D', 'group' => 'bank_accounts'],
            ['name' => 'Sales Account', 'code' => 'SALES', 'alias' => 'Sales Account', 'balance' => 'C', 'group' => 'sales_accounts'],
            ['name' => 'Purchase Account', 'code' => 'PURCHASE', 'alias' => 'Purchase Account', 'balance' => 'D', 'group' => 'purchase_accounts'],
            ['name' => 'Inventory / Stock Account', 'code' => 'INVENTORY', 'alias' => 'Inventory / Stock Account', 'balance' => 'D', 'group' => 'inventory_stock'],
            ['name' => 'Cost of Goods Sold', 'code' => 'COGS', 'alias' => 'Cost of Goods Sold', 'balance' => 'D', 'group' => 'cogs'],
            ['name' => 'Output VAT Account', 'code' => 'OUTPUT_VAT', 'alias' => 'Output VAT', 'balance' => 'C', 'group' => 'output_vat'],
            ['name' => 'Input VAT Account', 'code' => 'INPUT_VAT', 'alias' => 'Input VAT', 'balance' => 'D', 'group' => 'input_vat'],
            ['name' => 'Round Off Account', 'code' => 'ROUND_OFF', 'alias' => 'Round Off', 'balance' => 'D', 'group' => 'discount_roundoff'],
            ['name' => 'Sales Discount Account', 'code' => 'SALES_DISCOUNT', 'alias' => 'Sales Discount', 'balance' => 'D', 'group' => 'discount_roundoff'],
            ['name' => 'Purchase Discount Account', 'code' => 'PURCHASE_DISCOUNT', 'alias' => 'Purchase Discount', 'balance' => 'C', 'group' => 'other_income'],
            ['name' => 'Sales Return Account', 'code' => 'SALES_RETURN', 'alias' => 'Sales Return Account', 'balance' => 'D', 'group' => 'sales_accounts'],
            ['name' => 'Purchase Return Account', 'code' => 'PURCHASE_RETURN', 'alias' => 'Purchase Return Account', 'balance' => 'C', 'group' => 'purchase_accounts'],
            ['name' => 'Freight / Transport Account', 'code' => 'FREIGHT_TRANSPORT', 'alias' => 'Freight / Transport', 'balance' => 'D', 'group' => 'freight_transport'],

            // ── Balance-sheet control accounts ──
            // The sales/purchase posting pipelines fall back to these when a
            // document carries no explicit party ledger (walk-in customer, or a
            // bill without a supplier_account_id). Without them those documents
            // abort with "No customer receivable account could be resolved".
            ['name' => 'Sundry Debtors', 'code' => 'SUNDRY_DEBTORS', 'alias' => 'Sundry Debtors', 'balance' => 'D', 'group' => 'sundry_debtors'],
            ['name' => 'Customer Ledger', 'code' => 'CUSTOMER_LEDGER', 'alias' => 'Customer Ledger', 'balance' => 'D', 'group' => 'customer_ledger'],
            ['name' => 'Sundry Creditors', 'code' => 'SUNDRY_CREDITORS', 'alias' => 'Sundry Creditors', 'balance' => 'C', 'group' => 'sundry_creditors'],
            ['name' => 'Advance from Customers', 'code' => 'ADVANCE_FROM_CUSTOMERS', 'alias' => 'Advance from Customers', 'balance' => 'C', 'group' => 'advance_from_customers'],
            ['name' => 'Supplier Ledger', 'code' => 'SUPPLIER_LEDGER', 'alias' => 'Supplier Ledger', 'balance' => 'C', 'group' => 'supplier_ledger'],
            ['name' => 'TDS Payable', 'code' => 'TDS_PAYABLE', 'alias' => 'TDS Payable', 'balance' => 'C', 'group' => 'tds_payable'],

            // ── Additional Nepal system accounts (ported from v1 AccountSeeder) ──
            ['name' => 'Sales', 'code' => 'SALES_V1', 'alias' => 'Sales', 'balance' => 'C', 'group' => 'sales_accounts'],
            ['name' => 'Local Taxable Sales', 'code' => 'LOCAL_TAXABLE_SALES', 'alias' => 'Local Taxable Sales', 'balance' => 'C', 'group' => 'local_taxable_sales'],
            ['name' => 'Local Non-VAT Sales', 'code' => 'LOCAL_NON_VAT_SALES', 'alias' => 'Local Non VAT Sales', 'balance' => 'C', 'group' => 'local_non_vat_sales'],
            ['name' => 'Exempt Sales', 'code' => 'EXEMPT_SALES', 'alias' => 'Exempt Sales', 'balance' => 'C', 'group' => 'exempt_sales'],
            ['name' => 'Zero Rated Sales', 'code' => 'ZERO_RATED_SALES', 'alias' => 'Zero Rated Sales', 'balance' => 'C', 'group' => 'zero_rated_sales'],
            ['name' => 'Export Sales', 'code' => 'EXPORT_SALES', 'alias' => 'Export Sales', 'balance' => 'C', 'group' => 'export_sales'],
            ['name' => 'Service Sales', 'code' => 'SERVICE_SALES', 'alias' => 'Service Sales', 'balance' => 'C', 'group' => 'service_sales'],
            ['name' => 'Sales Return', 'code' => 'SALES_RETURN_V1', 'alias' => 'Sales Return', 'balance' => 'D', 'group' => 'sales_accounts'],
            ['name' => 'Output VAT', 'code' => 'OUTPUT_VAT_V1', 'alias' => 'Output VAT', 'balance' => 'C', 'group' => 'output_vat'],
            ['name' => 'Output VAT / VAT Payable', 'code' => 'OUTPUT_VAT_VAT_PAYABLE', 'alias' => 'Output VAT VAT Payable', 'balance' => 'C', 'group' => 'output_vat'],
            ['name' => 'VAT Payable to IRD', 'code' => 'VAT_PAYABLE_TO_IRD', 'alias' => 'VAT Payable to IRD', 'balance' => 'C', 'group' => 'vat_payable_ird'],
            ['name' => 'Purchase', 'code' => 'PURCHASE_V1', 'alias' => 'Purchase', 'balance' => 'D', 'group' => 'purchase_accounts'],
            ['name' => 'Local Taxable Purchase', 'code' => 'LOCAL_TAXABLE_PURCHASE', 'alias' => 'Local Taxable Purchase', 'balance' => 'D', 'group' => 'local_taxable_purchase'],
            ['name' => 'Local Non-VAT Purchase', 'code' => 'LOCAL_NON_VAT_PURCHASE', 'alias' => 'Local Non VAT Purchase', 'balance' => 'D', 'group' => 'local_non_vat_purchase'],
            ['name' => 'Exempt Purchase', 'code' => 'EXEMPT_PURCHASE', 'alias' => 'Exempt Purchase', 'balance' => 'D', 'group' => 'exempt_purchase'],
            ['name' => 'Zero Rated Purchase', 'code' => 'ZERO_RATED_PURCHASE', 'alias' => 'Zero Rated Purchase', 'balance' => 'D', 'group' => 'zero_rated_purchase'],
            ['name' => 'Import Purchase', 'code' => 'IMPORT_PURCHASE', 'alias' => 'Import Purchase', 'balance' => 'D', 'group' => 'import_purchase'],
            ['name' => 'Service Purchase', 'code' => 'SERVICE_PURCHASE', 'alias' => 'Service Purchase', 'balance' => 'D', 'group' => 'service_purchase'],
            ['name' => 'Capital Purchase', 'code' => 'CAPITAL_PURCHASE', 'alias' => 'Capital Purchase', 'balance' => 'D', 'group' => 'capital_purchase'],
            ['name' => 'Purchase Return', 'code' => 'PURCHASE_RETURN_V1', 'alias' => 'Purchase Return', 'balance' => 'C', 'group' => 'purchase_accounts'],
            ['name' => 'Input VAT', 'code' => 'INPUT_VAT_V1', 'alias' => 'Input VAT', 'balance' => 'D', 'group' => 'input_vat'],
        ];
    }

    protected function paymentMethodDefinitions(): array
    {
        // Single source of truth shared with the masters PaymentMethodSeeder
        // so the company-create path and provisioning write identical rows.
        return PaymentMethod::SEEDED_METHODS;
    }

    protected function taxCategoryDefinitions(): array
    {
        return [
            ['name' => 'No Tax', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null, 'is_default' => false],
            ['name' => 'VAT 13%', 'type' => 'goods', 'rate_local' => 13, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null, 'is_default' => true],
            ['name' => 'VAT Exempt', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => 'exempt', 'is_default' => false],
            ['name' => 'VAT Zero Rated', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => 'nil-rated', 'is_default' => false],
            ['name' => 'Non-VAT', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null, 'is_default' => false],
            ['name' => 'Import VAT', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 13, 'service_tax_rate' => 0, 'zero_tax_type' => null, 'is_default' => false],
        ];
    }

    protected function billSundryDefinitions(): array
    {
        return [
            ['label' => 'Discount', 'code' => 'DISC', 'type' => 'discount', 'calc_type' => 'percentage', 'apply_on' => 'taxable_amount', 'nature' => 'deduction', 'rate' => 0, 'account' => 'discount', 'sales' => true, 'purchase' => true, 'is_default' => true, 'sort_order' => 10],
            ['label' => 'Round Off', 'code' => 'ROUND', 'type' => 'rounding', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'rate' => 0, 'account' => 'round', 'sales' => true, 'purchase' => true, 'is_default' => true, 'sort_order' => 20],
            ['label' => 'Freight / Transport', 'code' => 'FREIGHT', 'type' => 'freight', 'calc_type' => 'flat', 'apply_on' => 'running_total', 'nature' => 'addition', 'rate' => 0, 'account' => 'freight', 'sales' => true, 'purchase' => true, 'is_default' => false, 'sort_order' => 30],
        ];
    }

    protected function voucherTypeDefinitions(): array
    {
        return [
            ['name' => 'Journal Voucher', 'code' => 'JV', 'nature' => 'journal'],
            ['name' => 'Payment Voucher', 'code' => 'PV', 'nature' => 'payment'],
            ['name' => 'Receipt Voucher', 'code' => 'RV', 'nature' => 'receipt'],
            ['name' => 'Contra Voucher', 'code' => 'CV', 'nature' => 'contra'],
            ['name' => 'Sales Voucher', 'code' => 'SV', 'nature' => 'sales'],
            ['name' => 'Purchase Voucher', 'code' => 'PUR', 'nature' => 'purchase'],
            ['name' => 'Opening Balance Voucher', 'code' => 'OB', 'nature' => 'opening_balance'],
            ['name' => 'Credit Note', 'code' => 'CN', 'nature' => 'credit_note'],
            ['name' => 'Sales Return', 'code' => 'SR', 'nature' => 'sales_return'],
        ];
    }

    protected function purchaseTypeDefinitions(): array
    {
        return [
            ['name' => 'Local Goods', 'code' => 'LOCAL_GOODS', 'purchase_nature' => 'local_goods', 'tax_mode' => 'taxable', 'is_default' => true],
            ['name' => 'Non VAT Purchase', 'code' => 'NON_VAT_PUR', 'purchase_nature' => 'non_vat_purchase', 'tax_mode' => 'non_vat', 'is_default' => false],
        ];
    }
}
