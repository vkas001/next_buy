<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use Tests\TenantTestCase;

/**
 * Tenant-tier accounting: the shared chart of accounts (account groups +
 * accounts) lives in the tenant DB and is managed from the tenant shell.
 */
class TenantAccountingApiTest extends TenantTestCase
{
    public function test_account_group_crud(): void
    {
        $create = $this->actingAsManagementUser()->postJson('/api/tenant/account-groups', [
            'name' => 'Current Assets',
            'group_nature' => 'asset',
            'normal_balance_type' => 'D',
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Current Assets');

        $id = $create->json('data.id');

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/account-groups')
            ->assertStatus(200);

        $this->actingAsManagementUser()
            ->putJson("/api/tenant/account-groups/{$id}", [
                'name' => 'Fixed Assets',
                'group_nature' => 'asset',
                'normal_balance_type' => 'D',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Fixed Assets');

        $this->actingAsManagementUser()
            ->deleteJson("/api/tenant/account-groups/{$id}")
            ->assertStatus(200);
    }

    public function test_account_crud_under_a_group(): void
    {
        $group = $this->actingAsManagementUser()->postJson('/api/tenant/account-groups', [
            'name' => 'Liabilities',
            'group_nature' => 'liability',
            'normal_balance_type' => 'C',
        ]);
        $group->assertStatus(201);
        $groupId = $group->json('data.id');

        $account = $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Accounts Payable',
            'account_group_id' => $groupId,
            'default_balance_type' => 'C',
        ]);

        $account->assertStatus(201)
            ->assertJsonPath('data.name', 'Accounts Payable');

        $id = $account->json('data.id');

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/accounts')
            ->assertStatus(200);

        $this->actingAsManagementUser()
            ->putJson("/api/tenant/accounts/{$id}", [
                'name' => 'Accounts Payable (Edited)',
                'account_group_id' => $groupId,
                'default_balance_type' => 'C',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Accounts Payable (Edited)');
    }

    public function test_account_routes_require_permissions(): void
    {
        $user = $this->noPermissionsUser();

        $this->actAs($user)
            ->getJson('/api/tenant/accounts')
            ->assertForbidden();

        $this->actAs($user)
            ->postJson('/api/tenant/accounts', [
                'name' => 'No Permission Account',
                'default_balance_type' => 'D',
            ])
            ->assertForbidden();

        $this->actAs($user)
            ->getJson('/api/tenant/account-groups')
            ->assertForbidden();

        $this->actAs($user)
            ->postJson('/api/tenant/account-groups', [
                'name' => 'No Permission Group',
                'group_nature' => 'asset',
                'normal_balance_type' => 'D',
            ])
            ->assertForbidden();
    }

    public function test_is_system_is_server_owned(): void
    {
        $account = $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Server Owned',
            'default_balance_type' => 'D',
            'is_system' => true,
        ]);

        $account->assertStatus(201)->assertJsonPath('data.is_system', false);

        $id = $account->json('data.id');

        $this->actingAsManagementUser()
            ->putJson("/api/tenant/accounts/{$id}", [
                'name' => 'Server Owned',
                'default_balance_type' => 'D',
                'is_system' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.is_system', false);
    }

    public function test_account_name_code_and_alias_must_be_unique(): void
    {
        $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Duplicate Account',
            'code' => 'DUP-ACC',
            'alias' => 'dup-acc',
            'default_balance_type' => 'D',
        ])->assertStatus(201);

        $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Duplicate Account',
            'code' => 'OTHER',
            'default_balance_type' => 'D',
        ])->assertStatus(422);

        $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Another Account',
            'code' => 'DUP-ACC',
            'default_balance_type' => 'D',
        ])->assertStatus(422);

        $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Another Account 2',
            'alias' => 'dup-acc',
            'default_balance_type' => 'D',
        ])->assertStatus(422);
    }

    public function test_system_account_group_cannot_be_deleted(): void
    {
        $group = $this->withinTenant(fn () => AccountGroup::create([
            'name' => 'System Assets',
            'code' => 'SYS-ASSETS',
            'group_nature' => 'asset',
            'normal_balance_type' => 'D',
            'is_system' => true,
        ]));

        $this->actingAsManagementUser()
            ->deleteJson("/api/tenant/account-groups/{$group->id}")
            ->assertStatus(409);
    }

    public function test_bank_accounts_can_be_managed_for_an_account(): void
    {
        $account = $this->actingAsManagementUser()->postJson('/api/tenant/accounts', [
            'name' => 'Bank Ledger',
            'default_balance_type' => 'D',
        ]);

        $account->assertStatus(201);
        $accountId = $account->json('data.id');

        $created = $this->actingAsManagementUser()->postJson(
            "/api/tenant/accounts/{$accountId}/bank-accounts",
            [
                'bank_name' => 'Test Bank',
                'account_number' => '000123456',
                'account_type' => 'savings',
                'is_default' => true,
            ]
        );

        $created->assertStatus(201)
            ->assertJsonPath('data.bank_name', 'Test Bank')
            ->assertJsonPath('data.is_default', true);

        $bankId = $created->json('data.id');
        $this->assertArrayNotHasKey('currency', $created->json('data'));
        $this->assertArrayNotHasKey('currency_id', $created->json('data'));
        $this->assertArrayNotHasKey('ifsc_code', $created->json('data'));

        // Duplicate account number for the same ledger account is rejected.
        $this->actingAsManagementUser()->postJson(
            "/api/tenant/accounts/{$accountId}/bank-accounts",
            ['bank_name' => 'Test Bank 2', 'account_number' => '000123456']
        )->assertStatus(422);

        // A second bank account; marking it default clears the first.
        $this->actingAsManagementUser()->postJson(
            "/api/tenant/accounts/{$accountId}/bank-accounts",
            ['bank_name' => 'Second Bank', 'account_number' => '000999999', 'is_default' => true]
        )->assertStatus(201);

        $list = $this->actingAsManagementUser()->getJson("/api/tenant/accounts/{$accountId}/bank-accounts");
        $list->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame('Second Bank', $list->json('data.0.bank_name'));

        // Deactivate instead of deleting.
        $this->actingAsManagementUser()->putJson(
            "/api/tenant/accounts/{$accountId}/bank-accounts/{$bankId}",
            ['bank_name' => 'Test Bank', 'account_number' => '000123456', 'is_active' => false]
        )->assertOk()->assertJsonPath('data.is_active', false);
    }

    protected function noPermissionsUser(): User
    {
        return $this->withinTenant(fn () => User::factory()->create([
            'name' => 'No Perms',
            'username' => 'noperms-accounting',
            'email' => 'noperms-accounting@example.com',
            'is_active' => true,
        ]));
    }

    /** Authenticate as a given user without a bearer token (permission gating only). */
    protected function actAs(User $user): static
    {
        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->actingAs($user, 'api');
    }
}
