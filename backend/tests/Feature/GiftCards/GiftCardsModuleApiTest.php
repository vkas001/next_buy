<?php

declare(strict_types=1);

namespace Tests\Feature\GiftCards;

use Ibiz\Modules\GiftCards\Models\GiftCard;
use Ibiz\Modules\GiftCards\Models\GiftCardTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier gift-cards API: issuance, reload, redemption and expiry over the
 * append-only movement ledger, with every movement posting to the shared ledger
 * through the kernel poster (no parallel ledger).
 */
class GiftCardsModuleApiTest extends GiftCardsTenantTestCase
{
    use InteractsWithGiftCardsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installGiftCardsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase((int) $this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_are_registered_under_the_module_prefix(): void
    {
        $expected = [
            'gc-cards.index',
            'gc-cards.store',
            'gc-cards.show',
            'gc-cards.transactions',
            'gc-cards.reload',
            'gc-cards.redeem',
            'gc-cards.expire',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('gc-cards.store');
        $this->assertNotNull($store);
        $this->assertSame('api/company/gift-cards', $store->uri());
        $this->assertContains('module.enabled:gift-cards', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $store->gatherMiddleware());
        $this->assertContains('permission:gc_card:create', $store->gatherMiddleware());

        $redeem = Route::getRoutes()->getByName('gc-cards.redeem');
        $this->assertNotNull($redeem);
        $this->assertContains('permission:gc_card:redeem', $redeem->gatherMiddleware());

        $this->assertTrue(Schema::connection('company')->hasTable('gc_core_marker'));
        $this->assertTrue(Schema::connection('company')->hasTable('gift_cards'));
        $this->assertTrue(Schema::connection('company')->hasTable('gift_card_transactions'));
    }

    public function test_issue_posts_cash_to_liability_and_sets_balance(): void
    {
        $response = $this->authCompany()->postJson('/api/company/gift-cards', [
            'initial_minor' => 50000,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.balance_minor', 50000);
        $response->assertJsonPath('data.type', GiftCard::TYPE_GIFT_CARD);
        $response->assertJsonPath('data.is_active', true);
        $this->assertNotEmpty($response->json('data.card_no'));

        $cardId = (int) $response->json('data.id');

        $this->onCompany((int) $this->company->id, function () use ($cardId): void {
            $card = GiftCard::query()->findOrFail($cardId);
            $this->assertSame(50000, (int) $card->balance_minor);

            $transaction = GiftCardTransaction::query()
                ->where('gift_card_id', $cardId)
                ->where('type', GiftCardTransaction::TYPE_ISSUE)
                ->firstOrFail();
            $this->assertSame(50000, (int) $transaction->amount_minor);
            $this->assertSame(50000, (int) $transaction->balance_after_minor);

            $company = DB::connection('company');
            $voucher = $company->table('vouchers')->where('source_type', 'gc_issue')->where('source_id', $transaction->id)->first();
            $this->assertNotNull($voucher, 'Issue did not post a ledger voucher.');

            $lines = $company->table('voucher_details')->where('voucher_id', $voucher->id)->get();
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('CASH') && $d->type === 'D'), 'Missing cash debit.');
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('ADVANCE_FROM_CUSTOMERS') && $d->type === 'C'), 'Missing gift-card liability credit.');
        });
    }

    public function test_reload_adds_value_and_posts_cash_to_liability(): void
    {
        $cardId = $this->issueCard(0);

        $response = $this->authCompany()->postJson("/api/company/gift-cards/{$cardId}/reload", [
            'amount_minor' => 10000,
        ]);

        $response->assertOk()->assertJsonPath('data.balance_minor', 10000);

        $this->onCompany((int) $this->company->id, function () use ($cardId): void {
            $transaction = GiftCardTransaction::query()
                ->where('gift_card_id', $cardId)
                ->where('type', GiftCardTransaction::TYPE_RELOAD)
                ->firstOrFail();

            $company = DB::connection('company');
            $voucher = $company->table('vouchers')->where('source_type', 'gc_reload')->where('source_id', $transaction->id)->first();
            $this->assertNotNull($voucher);

            $lines = $company->table('voucher_details')->where('voucher_id', $voucher->id)->get();
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('CASH') && $d->type === 'D'));
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('ADVANCE_FROM_CUSTOMERS') && $d->type === 'C'));
        });
    }

    public function test_redeem_reduces_balance_and_posts_liability_to_receivable(): void
    {
        $cardId = $this->issueCard(50000);

        $response = $this->authCompany()->postJson("/api/company/gift-cards/{$cardId}/redeem", [
            'amount_minor' => 20000,
            'reference' => 'INV-0001',
        ]);

        $response->assertOk()->assertJsonPath('data.balance_minor', 30000);

        $this->onCompany((int) $this->company->id, function () use ($cardId): void {
            $transaction = GiftCardTransaction::query()
                ->where('gift_card_id', $cardId)
                ->where('type', GiftCardTransaction::TYPE_REDEEM)
                ->firstOrFail();
            $this->assertSame(20000, (int) $transaction->amount_minor);
            $this->assertSame('INV-0001', $transaction->reference);

            $company = DB::connection('company');
            $voucher = $company->table('vouchers')->where('source_type', 'gc_redeem')->where('source_id', $transaction->id)->first();
            $this->assertNotNull($voucher);

            $lines = $company->table('voucher_details')->where('voucher_id', $voucher->id)->get();
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('ADVANCE_FROM_CUSTOMERS') && $d->type === 'D'));
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('SUNDRY_DEBTORS') && $d->type === 'C'));
        });
    }

    public function test_redeem_is_rejected_when_balance_is_insufficient(): void
    {
        $cardId = $this->issueCard(5000);

        $this->authCompany()->postJson("/api/company/gift-cards/{$cardId}/redeem", [
            'amount_minor' => 6000,
        ])->assertStatus(422)->assertJsonValidationErrors('amount_minor');

        $this->onCompany((int) $this->company->id, function () use ($cardId): void {
            $this->assertSame(5000, (int) GiftCard::query()->findOrFail($cardId)->balance_minor);
        });
    }

    public function test_redeem_is_rejected_when_the_card_has_expired(): void
    {
        $cardId = $this->issueCard(50000, ['expires_on' => now()->subDay()->toDateString()]);

        $this->authCompany()->postJson("/api/company/gift-cards/{$cardId}/redeem", [
            'amount_minor' => 1000,
        ])->assertStatus(422)->assertJsonValidationErrors('gift_card_id');
    }

    public function test_expire_releases_remaining_liability_and_deactivates_the_card(): void
    {
        $cardId = $this->issueCard(30000);

        $response = $this->authCompany()->postJson("/api/company/gift-cards/{$cardId}/expire");

        $response->assertOk()
            ->assertJsonPath('data.balance_minor', 0)
            ->assertJsonPath('data.is_active', false);

        $this->onCompany((int) $this->company->id, function () use ($cardId): void {
            $transaction = GiftCardTransaction::query()
                ->where('gift_card_id', $cardId)
                ->where('type', GiftCardTransaction::TYPE_EXPIRE)
                ->firstOrFail();

            $company = DB::connection('company');
            $voucher = $company->table('vouchers')->where('source_type', 'gc_expire')->where('source_id', $transaction->id)->first();
            $this->assertNotNull($voucher);

            $lines = $company->table('voucher_details')->where('voucher_id', $voucher->id)->get();
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('ADVANCE_FROM_CUSTOMERS') && $d->type === 'D'));
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('SALES') && $d->type === 'C'));
        });
    }

    public function test_store_credit_from_a_return_offsets_the_sales_return_account(): void
    {
        $response = $this->authCompany()->postJson('/api/company/gift-cards', [
            'type' => GiftCard::TYPE_STORE_CREDIT,
            'offset' => 'sales_return',
            'initial_minor' => 15000,
            'party_profile_id' => 42,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.type', GiftCard::TYPE_STORE_CREDIT);
        $response->assertJsonPath('data.balance_minor', 15000);
        $response->assertJsonPath('data.party_profile_id', 42);

        $cardId = (int) $response->json('data.id');

        $this->onCompany((int) $this->company->id, function () use ($cardId): void {
            $transaction = GiftCardTransaction::query()
                ->where('gift_card_id', $cardId)
                ->where('type', GiftCardTransaction::TYPE_ISSUE)
                ->firstOrFail();

            $company = DB::connection('company');
            $voucher = $company->table('vouchers')->where('source_type', 'gc_issue')->where('source_id', $transaction->id)->first();
            $this->assertNotNull($voucher);

            $lines = $company->table('voucher_details')->where('voucher_id', $voucher->id)->get();
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('SALES_RETURN') && $d->type === 'D'), 'Missing sales-return debit.');
            $this->assertTrue($lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('ADVANCE_FROM_CUSTOMERS') && $d->type === 'C'));
        });
    }

    public function test_lists_the_append_only_movement_ledger_newest_first(): void
    {
        $cardId = $this->issueCard(10000);

        $this->authCompany()->postJson("/api/company/gift-cards/{$cardId}/reload", [
            'amount_minor' => 5000,
        ])->assertOk();

        $this->authCompany()
            ->getJson("/api/company/gift-cards/{$cardId}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.type', GiftCardTransaction::TYPE_RELOAD)
            ->assertJsonPath('data.0.balance_after_minor', 15000)
            ->assertJsonPath('data.1.type', GiftCardTransaction::TYPE_ISSUE);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function issueCard(int $initialMinor, array $overrides = []): int
    {
        $response = $this->authCompany()->postJson('/api/company/gift-cards', array_merge([
            'initial_minor' => $initialMinor,
        ], $overrides));

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function accountId(string $code): int
    {
        return (int) DB::connection('company')->table('company_accounts')->where('code', $code)->value('id');
    }
}
