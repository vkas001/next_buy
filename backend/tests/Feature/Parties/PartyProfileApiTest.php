<?php

declare(strict_types=1);

namespace Tests\Feature\Parties;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

/**
 * Company-tier customer/supplier API.
 *
 * A party is linked to the tenant-shared chart of accounts through the
 * per-company bridge (`company_account_id` → `company_accounts`). A real sqlite
 * company database is provisioned so the CompanyScoped models and the
 * model-based validation rules resolve against the active company connection.
 */
class PartyProfileApiTest extends TenantTestCase
{
    use InteractsWithPartiesCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPartiesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_party_routes_are_registered_under_the_module_prefix(): void
    {
        $expected = [
            'party-profiles.index',
            'party-profiles.show',
            'party-profiles.store',
            'party-profiles.update',
            'party-profiles.destroy',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('party-profiles.store');

        $this->assertNotNull($store);
        $this->assertSame('api/company/parties/party-profiles', $store->uri());
        $this->assertContains('module.enabled:parties', $store->gatherMiddleware());
        $this->assertContains('permission:party_profile:create', $store->gatherMiddleware());

        $destroy = Route::getRoutes()->getByName('party-profiles.destroy');

        $this->assertNotNull($destroy);
        $this->assertContains('permission:party_profile:delete', $destroy->gatherMiddleware());
    }

    public function test_a_party_is_created_against_an_existing_company_account(): void
    {
        $bridge = $this->makeCompanyAccount('Sundry Debtors One', 'SD-1');

        $response = $this->authCompany()->postJson('/api/company/parties/party-profiles', [
            'company_account_id' => $bridge->id,
            'party_type' => 'customer',
            'is_customer' => true,
            'is_supplier' => false,
            'pan' => '123XXX',
            'mobile' => '98XXXXXXXX',
            'credit_limit' => 5000,
            'credit_days' => 15,
            'opening_due' => 0,
            'is_active' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.company_account_id', $bridge->id);
        $response->assertJsonPath('data.account.id', $bridge->account_id);
        $response->assertJsonPath('data.account.name', 'Sundry Debtors One');
        $response->assertJsonPath('data.account_name', 'Sundry Debtors One');
        // display_name prefers the account's print_name when present.
        $response->assertJsonPath('data.display_name', 'Sundry Debtors');
        $response->assertJsonPath('data.is_customer', true);
        // Money crosses the API in major units.
        $response->assertJsonPath('data.credit_limit', 50);
    }

    public function test_a_company_account_can_only_back_one_party(): void
    {
        $bridge = $this->makeCompanyAccount('Sundry Debtors Two', 'SD-2');

        $this->authCompany()->postJson('/api/company/parties/party-profiles', [
            'company_account_id' => $bridge->id,
            'party_type' => 'customer',
            'is_customer' => true,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/parties/party-profiles', [
            'company_account_id' => $bridge->id,
            'party_type' => 'supplier',
            'is_supplier' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('company_account_id');
    }

    public function test_the_company_account_link_is_required(): void
    {
        $this->authCompany()->postJson('/api/company/parties/party-profiles', [
            'party_type' => 'customer',
            'is_customer' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('company_account_id');
    }

    public function test_parties_can_be_listed_and_filtered_by_customer_or_supplier(): void
    {
        $customerBridge = $this->makeCompanyAccount('Debtor A', 'CUST-A');
        $supplierBridge = $this->makeCompanyAccount('Creditor A', 'SUPP-A', 'Sundry Creditors');

        $this->authCompany()->postJson('/api/company/parties/party-profiles', [
            'company_account_id' => $customerBridge->id,
            'party_type' => 'customer',
            'is_customer' => true,
            'is_supplier' => false,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/parties/party-profiles', [
            'company_account_id' => $supplierBridge->id,
            'party_type' => 'supplier',
            'is_customer' => false,
            'is_supplier' => true,
        ])->assertCreated();

        $customers = $this->authCompany()->getJson('/api/company/parties/party-profiles?is_customer=1');
        $customers->assertOk();
        $this->assertSame(1, count($customers->json('data')));
        $customers->assertJsonPath('data.0.account.name', 'Debtor A');

        $suppliers = $this->authCompany()->getJson('/api/company/parties/party-profiles?is_supplier=1');
        $suppliers->assertOk();
        $this->assertSame(1, count($suppliers->json('data')));
        $suppliers->assertJsonPath('data.0.account.name', 'Creditor A');
    }

    /**
     * Create a tenant-shared ledger account + its per-company bridge.
     */
    private function makeCompanyAccount(string $accountName, string $code, string $group = 'Sundry Debtors'): CompanyAccount
    {
        /** @var CompanyAccount $bridge */
        $accountId = $this->withinTenant(function () use ($accountName, $code, $group): int {
            return (int) Account::create([
                'name' => $accountName,
                'code' => $code,
                'alias' => strtolower($code),
                'print_name' => $group,
                'is_active' => true,
                'default_balance_type' => 'D',
            ])->id;
        });

        return CompanyAccount::on('company')->create([
            'account_id' => $accountId,
            'code' => $code,
            'is_active' => true,
        ]);
    }
}
