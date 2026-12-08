<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\User;

/**
 * Z-Report (retail plan P6): the read-only reconciliation over a terminal
 * session's posted sales/payments, exposed at
 * `api/company/sales/pos/sessions/{id}/z-report`.
 */
class ZReportApiTest extends SalesTenantTestCase
{
    use InteractsWithSalesCompany;

    protected const TENANT_ID = 'zreptest';

    /** @var array<string, int> */
    private array $sales;

    /** @var array<string, int> */
    private array $pos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->sales = $this->seedSalesPostingFixtures();
        $this->seedStockMaster(
            $this->sales['branch_id'],
            $this->sales['item_id'],
            $this->sales['item_unit_id'],
            100,
            50,
        );
        $this->pos = $this->seedPosFixtures($this->sales);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_z_report_summarises_a_closed_session(): void
    {
        $session = $this->openSession(5000);
        $this->recordSale($session['id']);

        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$session['id'].'/close', [
                'closing_cash' => 1,
                'counts' => [
                    ['cash_denomination_id' => $this->pos['denomination_5000_id'], 'count' => 1],
                    ['cash_denomination_id' => $this->pos['denomination_1000_id'], 'count' => 2],
                ],
            ])
            ->assertOk();

        $response = $this->authCompany()
            ->getJson('/api/company/sales/pos/sessions/'.$session['id'].'/z-report')
            ->assertOk();

        // Cash reconciliation reuses the figures TerminalSessionService stored.
        $response->assertJsonPath('data.session.id', $session['id']);
        $response->assertJsonPath('data.session.status', 'closed');
        $response->assertJsonPath('data.session.opening_cash', 5000);
        $response->assertJsonPath('data.session.expected_cash', 6000);
        $response->assertJsonPath('data.session.counted_cash', 7000);
        $response->assertJsonPath('data.session.cash_variance', 1000);

        // Sales + tax summary.
        $response->assertJsonPath('data.totals.document_count', 1);
        $response->assertJsonPath('data.totals.total_amount', 1000);
        $response->assertJsonPath('data.totals.tax_amount', 0);

        // Tenders by type.
        $response->assertJsonCount(1, 'data.tenders');
        $response->assertJsonPath('data.tenders.0.tender_type', 'cash');
        $response->assertJsonPath('data.tenders.0.total_amount', 1000);
        $response->assertJsonPath('data.tenders.0.payment_count', 1);

        // Nothing voided or returned in this session.
        $response->assertJsonPath('data.voids.count', 0);
        $response->assertJsonPath('data.returns.count', 0);
    }

    public function test_z_report_is_available_before_close_with_zero_totals(): void
    {
        $session = $this->openSession(5000);

        $response = $this->authCompany()
            ->getJson('/api/company/sales/pos/sessions/'.$session['id'].'/z-report')
            ->assertOk();

        $response->assertJsonPath('data.session.status', 'open');
        $response->assertJsonPath('data.totals.document_count', 0);
        $response->assertJsonPath('data.totals.total_amount', 0);
        $response->assertJsonCount(0, 'data.tenders');
    }

    public function test_z_report_permissions_are_enforced(): void
    {
        $session = $this->openSession(5000);
        $user = $this->createPermissionlessCompanyUser();

        $this->authCompanyAs($user)
            ->getJson('/api/company/sales/pos/sessions/'.$session['id'].'/z-report')
            ->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function openSession(int $openingCash): array
    {
        return $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => $openingCash,
            ])
            ->assertCreated()
            ->json('data');
    }

    private function recordSale(int $sessionId): void
    {
        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$sessionId.'/sales', $this->salePayload())
            ->assertCreated();
    }

    /**
     * @return array<string, mixed>
     */
    private function salePayload(): array
    {
        return [
            'sales_document_type_id' => $this->sales['sales_document_type_id'],
            'branch_id' => $this->sales['branch_id'],
            'customer_id' => $this->sales['customer_id'],
            'account_id' => $this->sales['revenue_account_id'],
            'document_date' => now()->toDateString(),
            'payment_terms' => 'cash',
            'payment_type' => 'cash',
            'amount' => 1000,
            'payment_method_id' => $this->pos['cash_method_id'],
            'tender_amount' => 2000,
            'items' => [
                [
                    'item_id' => $this->sales['item_id'],
                    'item_unit_id' => $this->sales['item_unit_id'],
                    'quantity' => 1,
                    'unit_price' => 1000,
                    'tax_percent' => 0,
                ],
            ],
        ];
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
