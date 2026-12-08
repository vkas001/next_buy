<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Held / suspended / layaway carts (retail plan P1) under
 * `api/company/sales/sales-holds`: park a cart (with an optional deposit posted
 * DR cash / CR Advance from Customers through the kernel), resume, convert to a
 * draft sale, and cancel with a deposit refund.
 */
class SalesHoldApiTest extends SalesTenantTestCase
{
    use InteractsWithSalesCompany;

    /** @var array<string, int> */
    private array $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->sales = $this->seedSalesPostingFixtures();
        $this->seedHoldLedgerAccounts();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_park_a_cart_without_a_deposit(): void
    {
        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-holds', $this->holdPayload())
            ->assertCreated();

        $response->assertJsonPath('data.status', 'held');
        $response->assertJsonPath('data.deposit_minor', 0);
        $response->assertJsonPath('data.can_resume', true);
        $response->assertJsonPath('data.can_convert', true);
        $response->assertJsonCount(1, 'data.items');
        $this->assertNotEmpty($response->json('data.hold_number'));

        $this->assertSame(
            0,
            DB::connection('company')->table('vouchers')
                ->where('source_type', 'sales_document_hold')
                ->count(),
        );
    }

    public function test_a_deposit_posts_dr_cash_cr_advance_from_customers(): void
    {
        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-holds', $this->holdPayload(deposit: 5000))
            ->assertCreated();

        $response->assertJsonPath('data.deposit_minor', 5000);
        $holdId = (int) $response->json('data.id');

        $voucherId = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document_hold')
            ->where('source_id', $holdId)
            ->value('id');

        $this->assertNotNull($voucherId);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $voucherId)
            ->get();

        $cash = $this->accountId('CASH');
        $advance = $this->accountId('ADVANCE_FROM_CUSTOMERS');

        $this->assertSame(5000, (int) $details->firstWhere('company_account_id', $cash)->amount);
        $this->assertSame('D', $details->firstWhere('company_account_id', $cash)->type);
        $this->assertSame(5000, (int) $details->firstWhere('company_account_id', $advance)->amount);
        $this->assertSame('C', $details->firstWhere('company_account_id', $advance)->type);
    }

    public function test_resume_returns_the_cart_and_only_held_carts_can_resume(): void
    {
        $hold = $this->parkCart();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/resume')
            ->assertOk()
            ->assertJsonPath('data.status', 'resumed');

        // A resumed cart cannot be resumed again.
        $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/resume')
            ->assertStatus(422);
    }

    public function test_convert_creates_a_draft_sale_and_links_the_hold(): void
    {
        $hold = $this->parkCart();

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/convert', [
                'sales_document_type_id' => $this->sales['sales_document_type_id'],
            ])
            ->assertCreated();

        $response->assertJsonPath('data.document.document_status', 'draft');
        $response->assertJsonPath('data.document.total_amount', 3000);
        $response->assertJsonCount(1, 'data.document.items');
        $response->assertJsonPath('data.hold.status', 'converted');

        $documentId = (int) $response->json('data.document.id');
        $response->assertJsonPath('data.hold.sales_document_id', $documentId);

        $this->assertSame(
            $documentId,
            (int) DB::connection('company')->table('sales_document_holds')
                ->where('id', $hold['id'])
                ->value('sales_document_id'),
        );
    }

    public function test_cancel_refunds_the_deposit(): void
    {
        $hold = $this->parkCart(deposit: 5000);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/cancel', [
                'cancellation_reason' => 'Customer changed mind',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $voucherId = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document_hold_refund')
            ->where('source_id', $hold['id'])
            ->value('id');

        $this->assertNotNull($voucherId);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $voucherId)
            ->get();

        $cash = $this->accountId('CASH');
        $advance = $this->accountId('ADVANCE_FROM_CUSTOMERS');

        // Refund reverses the deposit: DR advance / CR cash.
        $this->assertSame('D', $details->firstWhere('company_account_id', $advance)->type);
        $this->assertSame('C', $details->firstWhere('company_account_id', $cash)->type);
    }

    public function test_cancel_without_a_deposit_writes_no_voucher(): void
    {
        $hold = $this->parkCart();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(
            0,
            DB::connection('company')->table('vouchers')
                ->whereIn('source_type', ['sales_document_hold', 'sales_document_hold_refund'])
                ->count(),
        );
    }

    public function test_a_converted_hold_cannot_be_cancelled(): void
    {
        $hold = $this->parkCart();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/convert', [
                'sales_document_type_id' => $this->sales['sales_document_type_id'],
            ])
            ->assertCreated();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-holds/'.$hold['id'].'/cancel')
            ->assertStatus(422);
    }

    public function test_hold_permissions_are_enforced(): void
    {
        $this->authCompany()->getJson('/api/company/sales/sales-holds')->assertOk();

        $user = $this->createPermissionlessCompanyUser();

        $this->authCompanyAs($user)
            ->getJson('/api/company/sales/sales-holds')
            ->assertForbidden();

        $this->authCompanyAs($user)
            ->postJson('/api/company/sales/sales-holds', $this->holdPayload())
            ->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function parkCart(int $deposit = 0): array
    {
        return $this->authCompany()
            ->postJson('/api/company/sales/sales-holds', $this->holdPayload(deposit: $deposit))
            ->assertCreated()
            ->json('data');
    }

    /**
     * @return array<string, mixed>
     */
    private function holdPayload(int $deposit = 0, ?string $pickupOn = null): array
    {
        return [
            'sales_document_type_id' => $this->sales['sales_document_type_id'],
            'branch_id' => $this->sales['branch_id'],
            'customer_id' => $this->sales['customer_id'],
            'account_id' => $this->sales['revenue_account_id'],
            'deposit_minor' => $deposit,
            'pickup_on' => $pickupOn,
            'notes' => 'Layaway pickup',
            'items' => [
                [
                    'item_id' => $this->sales['item_id'],
                    'item_unit_id' => $this->sales['item_unit_id'],
                    'quantity' => 2,
                    'unit_price' => 1500,
                    'tax_percent' => 0,
                ],
            ],
        ];
    }

    private function accountId(string $code): int
    {
        return (int) DB::connection('company')->table('company_accounts')
            ->where('code', $code)
            ->value('id');
    }

    private function createPermissionlessCompanyUser(): User
    {
        $user = null;

        $this->withinTenant(function () use (&$user): void {
            $user = User::factory()->create([
                'name' => 'No Perms',
                'username' => 'noperms',
                'email' => 'noperms@example.com',
                'is_active' => true,
            ]);

            $user->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        return $user;
    }

    private function authCompanyAs(User $user): static
    {
        $token = $user->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

        app('auth')->forgetGuards();

        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->withToken($token->accessToken);
    }
}
