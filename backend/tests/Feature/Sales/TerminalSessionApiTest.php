<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * POS terminal session lifecycle (phase 4): open / record sale / suspend /
 * resume / close with cash-count reconciliation, under api/company/sales/pos.
 *
 * Terminal/session tables ship in the 14_terminal company migration set (they
 * are CompanyScoped operational data), so the harness migrates that folder into
 * the sqlite company database alongside the sales tables.
 */
class TerminalSessionApiTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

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

    public function test_terminals_index_lists_company_active_terminals(): void
    {
        $response = $this->authCompany()
            ->getJson('/api/company/sales/pos/terminals')
            ->assertOk();

        $response->assertJsonPath('data.0.id', $this->pos['terminal_id']);
        $response->assertJsonPath('data.0.terminal_code', 'TILL-01');
        $response->assertJsonPath('data.0.branch_id', $this->sales['branch_id']);
        $response->assertJsonPath('data.0.is_active', true);
    }

    public function test_open_creates_an_open_session_with_a_server_allocated_number(): void
    {
        $response = $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => 5000,
            ])
            ->assertCreated();

        $response->assertJsonPath('data.status', 'open');
        $response->assertJsonPath('data.opening_cash', 5000);
        $response->assertJsonPath('data.terminal_id', $this->pos['terminal_id']);
        $this->assertNotEmpty($response->json('data.session_number'));

        $this->assertSame(1, DB::connection('company')->table('terminal_sessions')->count());
    }

    public function test_duplicate_open_on_the_same_terminal_is_rejected(): void
    {
        $this->openSession();

        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => 1000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('terminal_id');

        $this->assertSame(1, DB::connection('company')->table('terminal_sessions')->count());
    }

    public function test_record_sale_posts_the_document_and_updates_session_totals(): void
    {
        $session = $this->openSession();

        $response = $this->authCompany()
            ->postJson(
                '/api/company/sales/pos/sessions/'.$session['id'].'/sales',
                $this->salePayload(),
            )
            ->assertCreated();

        $response->assertJsonPath('data.document.document_status', 'posted');
        $response->assertJsonPath('data.document.is_pos', true);
        $response->assertJsonPath('data.document.terminal_session_id', $session['id']);
        $response->assertJsonPath('data.document.total_amount', 1000);
        // change_due is recomputed server-side from the posted total.
        $response->assertJsonPath('data.payment.change_due', 1000);
        $response->assertJsonPath('data.payment.amount', 1000);
        $response->assertJsonPath('data.session.status', 'active');
        $response->assertJsonPath('data.session.total_sales', 1000);
        $response->assertJsonPath('data.session.cash_sales_total', 1000);
        $response->assertJsonPath('data.session.card_sales_total', 0);
        $response->assertJsonPath('data.session.sale_count', 1);

        $documentId = (int) $response->json('data.document.id');

        $this->assertSame(
            1,
            DB::connection('company')->table('terminal_session_sales')
                ->where('terminal_session_id', $session['id'])
                ->where('sales_document_id', $documentId)
                ->count(),
        );

        $this->assertSame(
            1,
            DB::connection('company')->table('vouchers')
                ->where('source_type', 'sales_document')
                ->where('source_id', $documentId)
                ->count(),
        );

        $this->assertSame(
            1,
            DB::connection('company')->table('stock_transactions')
                ->where('reference_type', 'sales_document')
                ->where('reference_id', $documentId)
                ->count(),
        );
    }

    public function test_suspend_blocks_sales_and_close_until_resumed(): void
    {
        $session = $this->openSession();

        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$session['id'].'/suspend')
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        // A suspended session still occupies the terminal.
        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => 0,
            ])
            ->assertStatus(422);

        // And it cannot be closed until it is resumed.
        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$session['id'].'/close', [
                'closing_cash' => 0,
            ])
            ->assertStatus(422);

        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$session['id'].'/resume')
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_close_reconciles_counted_cash_and_records_variance(): void
    {
        $session = $this->openSession(5000);
        $this->recordSale($session['id']);

        // Opening 5000 + net cash sale 1000 = expected 6000.
        // Counted: 5000×1 + 1000×2 = 7000 -> +1000 over.
        $response = $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$session['id'].'/close', [
                // Deliberately wrong client figure: counted denominations win.
                'closing_cash' => 1,
                'counts' => [
                    ['cash_denomination_id' => $this->pos['denomination_5000_id'], 'count' => 1],
                    ['cash_denomination_id' => $this->pos['denomination_1000_id'], 'count' => 2],
                ],
                'notes' => 'Counted 7000',
            ])
            ->assertOk();

        $response->assertJsonPath('data.status', 'closed');
        $response->assertJsonPath('data.closing_cash', 7000);
        $response->assertJsonPath('data.expected_cash', 6000);
        $response->assertJsonPath('data.difference_amount', 1000);
        $this->assertNotNull($response->json('data.closed_at'));

        $this->assertSame(
            2,
            DB::connection('company')->table('terminal_session_cash_counts')
                ->where('terminal_session_id', $session['id'])
                ->count(),
        );

        $this->assertSame(
            1000,
            (int) DB::connection('company')->table('terminal_session_payment_counts')
                ->where('terminal_session_id', $session['id'])
                ->where('payment_method_id', $this->pos['cash_method_id'])
                ->value('counted_amount'),
        );

        // A closed session cannot be closed again.
        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$session['id'].'/close', [
                'closing_cash' => 0,
            ])
            ->assertStatus(422);
    }

    public function test_show_returns_the_session_with_its_sales_and_counts(): void
    {
        $session = $this->openSession(5000);
        $this->recordSale($session['id']);

        $response = $this->authCompany()
            ->getJson('/api/company/sales/pos/sessions/'.$session['id'])
            ->assertOk();

        $response->assertJsonPath('data.sale_count', 1);
        $response->assertJsonCount(1, 'data.sales');
        $response->assertJsonPath('data.sales.0.total_amount', 1000);
    }

    public function test_sessions_index_filters_by_status_and_terminal(): void
    {
        $this->openSession();

        $response = $this->authCompany()
            ->getJson('/api/company/sales/pos/sessions?status=open&terminal_id='.$this->pos['terminal_id'])
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.status', 'open');

        $this->authCompany()
            ->getJson('/api/company/sales/pos/sessions?status=closed')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_terminal_permissions_are_enforced(): void
    {
        $this->authCompany()
            ->getJson('/api/company/sales/pos/terminals')
            ->assertOk();

        // A company-assigned user with no Spatie permissions is denied.
        $user = $this->createPermissionlessCompanyUser();

        $this->authCompanyAs($user)
            ->getJson('/api/company/sales/pos/terminals')
            ->assertForbidden();

        $this->authCompanyAs($user)
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => 0,
            ])
            ->assertForbidden();
    }

    /**
     * A company-assigned management user with no Spatie permissions at all.
     */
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

        // The auth manager caches the resolved user across requests within one
        // test; drop the guards so this request authenticates as `$user`.
        app('auth')->forgetGuards();

        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->withToken($token->accessToken);
    }

    /**
     * @return array<string, mixed>
     */
    private function openSession(int $openingCash = 5000): array
    {
        return $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => $openingCash,
                'notes' => 'Morning shift',
            ])
            ->assertCreated()
            ->json('data');
    }

    private function recordSale(int $sessionId): array
    {
        return $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/'.$sessionId.'/sales', $this->salePayload())
            ->assertCreated()
            ->json('data');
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
}
