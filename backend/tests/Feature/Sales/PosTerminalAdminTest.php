<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalSession;
use App\Models\Tenant\Terminal\TerminalType;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * POS terminal registration (D18): terminal-type and terminal CRUD.
 *
 * Terminals are company-tier master data, so these endpoints must never accept
 * or write `company_id` — the active company database is implied by the
 * CompanyScoped connection.
 */
class PosTerminalAdminTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

    private array $fixtures;

    private array $pos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->fixtures = $this->seedSalesPostingFixtures();
        $this->pos = $this->seedPosFixtures($this->fixtures);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_terminal_type_can_be_created(): void
    {
        $response = $this->authCompany()->postJson('/api/company/sales/pos/terminal-types', [
            'name' => 'Self Checkout',
            'code' => 'self-checkout',
            'description' => 'Customer-facing kiosk',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Self Checkout')
            ->assertJsonPath('data.code', 'self-checkout')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.terminals_count', 0);

        $this->withinCompany(function (): void {
            $this->assertSame(1, TerminalType::query()->where('code', 'self-checkout')->count());
        });
    }

    public function test_terminal_type_code_must_be_unique(): void
    {
        // 'pos' is seeded by seedPosFixtures().
        $this->authCompany()->postJson('/api/company/sales/pos/terminal-types', [
            'name' => 'Duplicate POS',
            'code' => 'pos',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_terminal_type_with_terminals_cannot_be_deleted(): void
    {
        $typeId = $this->pos['terminal_type_id'];

        $this->authCompany()
            ->deleteJson("/api/company/sales/pos/terminal-types/{$typeId}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');

        $this->withinCompany(function () use ($typeId): void {
            $this->assertNotNull(TerminalType::query()->find($typeId));
        });
    }

    public function test_terminal_type_can_be_updated(): void
    {
        $typeId = $this->pos['terminal_type_id'];

        $this->authCompany()
            ->putJson("/api/company/sales/pos/terminal-types/{$typeId}", [
                'name' => 'Checkout Counter',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Checkout Counter')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.terminals_count', 1);
    }

    public function test_terminal_can_be_created_without_company_id(): void
    {
        $response = $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => $this->pos['terminal_type_id'],
            'terminal_code' => 'TILL-02',
            'name' => 'Garden Counter',
            'branch_id' => $this->fixtures['branch_id'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.terminal_code', 'TILL-02')
            ->assertJsonPath('data.branch_id', $this->fixtures['branch_id'])
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.terminal_type.code', 'pos');

        // Terminals are CompanyScoped: the row lands in the active company's own
        // database, so the legacy `company_id` column must stay unset.
        $this->withinCompany(function (): void {
            $terminal = Terminal::query()->where('terminal_code', 'TILL-02')->firstOrFail();

            $raw = DB::connection('company')->table('terminals')
                ->where('id', $terminal->id)
                ->value('company_id');

            $this->assertNotSame($this->company->id, (int) $raw);
        });
    }

    /**
     * `company_id` in a request BODY is not payload data: ResolveTenantBusinessContext
     * treats it as the company-scope selector (input beats the X-Company-ID header)
     * and rejects it when the caller holds no assignment for that company. This is
     * why a POS client must never put `company_id` in a cart/payment body.
     */
    public function test_body_company_id_is_a_scope_selector_not_payload_data(): void
    {
        $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => $this->pos['terminal_type_id'],
            'terminal_code' => 'TILL-03',
            'name' => 'Spare Counter',
            'branch_id' => $this->fixtures['branch_id'],
            'company_id' => 9999,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Invalid company scope.');

        $this->withinCompany(function (): void {
            $this->assertNull(Terminal::query()->where('terminal_code', 'TILL-03')->first());
        });
    }

    public function test_terminal_code_must_be_unique(): void
    {
        // 'TILL-01' is seeded by seedPosFixtures().
        $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => $this->pos['terminal_type_id'],
            'terminal_code' => 'TILL-01',
            'name' => 'Duplicate Till',
        ])->assertStatus(422)->assertJsonValidationErrors('terminal_code');
    }

    public function test_terminal_requires_a_valid_terminal_type(): void
    {
        $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => 999999,
            'terminal_code' => 'TILL-04',
            'name' => 'Ghost Till',
        ])->assertStatus(422)->assertJsonValidationErrors('terminal_type_id');
    }

    public function test_terminal_status_defaults_is_active_consistently(): void
    {
        $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => $this->pos['terminal_type_id'],
            'terminal_code' => 'TILL-05',
            'name' => 'Under Repair',
            'status' => 'maintenance',
        ])->assertCreated()->assertJsonPath('data.status', 'maintenance');

        $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => $this->pos['terminal_type_id'],
            'terminal_code' => 'TILL-06',
            'name' => 'Retired',
            'status' => 'offline',
        ])->assertCreated()->assertJsonPath('data.is_active', false);

        $this->authCompany()->postJson('/api/company/sales/pos/terminals', [
            'terminal_type_id' => $this->pos['terminal_type_id'],
            'terminal_code' => 'TILL-07',
            'name' => 'Bad Status',
            'status' => 'banana',
        ])->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_terminal_can_be_updated_and_shown(): void
    {
        $terminalId = $this->pos['terminal_id'];

        $this->authCompany()
            ->putJson("/api/company/sales/pos/terminals/{$terminalId}", [
                'name' => 'Renamed Counter',
                'serial_number' => 'SN-12345',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Counter')
            ->assertJsonPath('data.serial_number', 'SN-12345');

        $this->authCompany()
            ->getJson("/api/company/sales/pos/terminals/{$terminalId}")
            ->assertOk()
            ->assertJsonPath('data.id', $terminalId)
            ->assertJsonPath('data.name', 'Renamed Counter');
    }

    public function test_terminal_with_an_unclosed_session_cannot_be_deleted(): void
    {
        $terminalId = $this->pos['terminal_id'];

        $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $terminalId,
                'opening_cash' => 0,
            ])->assertCreated();

        $this->authCompany()
            ->deleteJson("/api/company/sales/pos/terminals/{$terminalId}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');

        $this->withinCompany(function () use ($terminalId): void {
            $this->assertNotNull(Terminal::query()->find($terminalId));
        });
    }

    public function test_terminal_can_be_deleted_once_sessions_are_closed(): void
    {
        $sessionId = $this->authCompany()
            ->postJson('/api/company/sales/pos/sessions/open', [
                'terminal_id' => $this->pos['terminal_id'],
                'opening_cash' => 0,
            ])->assertCreated()->json('data.id');

        $this->authCompany()
            ->postJson("/api/company/sales/pos/sessions/{$sessionId}/close", [
                'closing_cash' => 0,
                'counted_cash_minor' => 0,
            ])->assertOk();

        $this->authCompany()
            ->deleteJson("/api/company/sales/pos/terminals/{$this->pos['terminal_id']}")
            ->assertNoContent();

        $this->withinCompany(function (): void {
            $this->assertNull(Terminal::query()->find($this->pos['terminal_id']));
            $this->assertSame(0, TerminalSession::query()->count());
        });
    }

    public function test_terminal_types_index_lists_types_with_counts(): void
    {
        $response = $this->authCompany()->getJson('/api/company/sales/pos/terminal-types');
        $response->assertOk();

        $pos = collect($response->json('data'))->firstWhere('code', 'pos');

        $this->assertNotNull($pos);
        $this->assertSame(1, $pos['terminals_count']);
    }

    public function test_terminals_index_exposes_the_terminal_type(): void
    {
        $response = $this->authCompany()->getJson('/api/company/sales/pos/terminals');
        $response->assertOk();

        $terminal = collect($response->json('data'))
            ->firstWhere('id', $this->pos['terminal_id']);

        $this->assertNotNull($terminal);
        $this->assertSame('POS', $terminal['terminal_type']['name']);
    }

    /**
     * Company-scoped models only resolve the company database once
     * `tenant.company_id` is set, so assertions run inside the tenant context.
     */
    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
