<?php

declare(strict_types=1);

namespace Tests\Feature\Loyalty;

use Ibiz\Modules\Loyalty\Models\LoyaltyAccount;
use Ibiz\Modules\Loyalty\Models\LoyaltyEntry;
use Ibiz\Modules\Loyalty\Services\LoyaltyService;

class LoyaltyModuleApiTest extends LoyaltyTenantTestCase
{
    use InteractsWithLoyaltyCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installLoyaltyModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase((int) $this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_creates_a_loyalty_account_with_a_server_allocated_number(): void
    {
        $response = $this->authCompany()
            ->postJson('/api/company/loyalty/accounts', ['name' => 'Jane Doe'])
            ->assertStatus(201)
            ->assertJsonPath('data.tier', 'bronze')
            ->assertJsonPath('data.current_points', 0)
            ->assertJsonPath('data.lifetime_points', 0);

        $this->assertNotEmpty($response->json('data.account_no'));
    }

    public function test_creates_a_reward(): void
    {
        $this->authCompany()
            ->postJson('/api/company/loyalty/rewards', [
                'name' => 'NPR 100 off',
                'code' => 'R100',
                'points_cost' => 500,
                'discount_minor' => 10000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.points_cost', 500)
            ->assertJsonPath('data.discount_minor', 10000);
    }

    public function test_redeems_a_reward_and_posts_the_ledger_voucher(): void
    {
        $account = $this->seedAccountWithPoints(1000);

        $reward = $this->authCompany()
            ->postJson('/api/company/loyalty/rewards', [
                'name' => 'NPR 100 off',
                'points_cost' => 500,
                'discount_minor' => 10000,
            ])
            ->assertStatus(201)
            ->json('data');

        $response = $this->authCompany()
            ->postJson("/api/company/loyalty/accounts/{$account->id}/redeem", [
                'loyalty_reward_id' => $reward['id'],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.points_spent', 500)
            ->assertJsonPath('data.discount_minor', 10000);

        $voucherId = $response->json('data.voucher_id');
        $this->assertNotNull($voucherId, 'Redemption must post a ledger voucher.');

        $redemptionId = (int) $response->json('data.id');

        $this->onCompany((int) $this->company->id, function () use ($account, $voucherId, $redemptionId): void {
            $this->assertSame(500, (int) LoyaltyAccount::query()->findOrFail($account->id)->current_points);

            $this->assertDatabaseHas('vouchers', ['id' => (int) $voucherId], 'company');
            $this->assertDatabaseHas('loyalty_redemptions', ['id' => $redemptionId, 'voucher_id' => (int) $voucherId], 'company');

            $entry = LoyaltyEntry::query()
                ->where('loyalty_account_id', $account->id)
                ->where('type', LoyaltyEntry::TYPE_REDEMPTION)
                ->firstOrFail();
            $this->assertSame(-500, (int) $entry->points);
        });
    }

    public function test_rejects_redemption_when_points_are_insufficient(): void
    {
        $account = $this->seedAccountWithPoints(100);

        $reward = $this->authCompany()
            ->postJson('/api/company/loyalty/rewards', [
                'name' => 'Premium',
                'points_cost' => 500,
                'discount_minor' => 10000,
            ])
            ->json('data');

        $this->authCompany()
            ->postJson("/api/company/loyalty/accounts/{$account->id}/redeem", [
                'loyalty_reward_id' => $reward['id'],
            ])
            ->assertStatus(422);
    }

    public function test_lists_the_append_only_points_ledger(): void
    {
        $account = $this->seedAccountWithPoints(250);

        $this->authCompany()
            ->getJson("/api/company/loyalty/accounts/{$account->id}/entries")
            ->assertStatus(200)
            ->assertJsonPath('data.0.points', 250)
            ->assertJsonPath('data.0.type', LoyaltyEntry::TYPE_ACCRUAL);
    }

    /**
     * Create an account in the company DB and accrue points via the ledger.
     */
    private function seedAccountWithPoints(int $points): LoyaltyAccount
    {
        return $this->onCompany((int) $this->company->id, function () use ($points): LoyaltyAccount {
            $account = LoyaltyAccount::create([
                'name' => 'Jane Doe',
                'account_no' => 'L-00001',
            ]);

            app(LoyaltyService::class)->accrue($account, $points, 'manual', null, 'Test accrual');

            return $account->refresh();
        });
    }
}
