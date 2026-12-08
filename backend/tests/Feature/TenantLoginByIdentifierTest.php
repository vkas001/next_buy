<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TenantTestCase;

class TenantLoginByIdentifierTest extends TenantTestCase
{
    public function test_tenant_login_with_email_in_username_field_works(): void
    {
        $this->withinTenant(fn () => User::factory()->create([
            'name' => 'Email Login',
            'username' => 'emaillogin',
            'email' => 'emaillogin@example.com',
            'is_active' => true,
        ]));

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->postJson('/api/tenant/auth/login', [
                'username' => 'emaillogin@example.com',
                'password' => 'password',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['token']);
    }

    public function test_tenant_login_still_accepts_plain_username(): void
    {
        $this->withinTenant(fn () => User::factory()->create([
            'name' => 'Plain User',
            'username' => 'plainuser',
            'email' => 'plainuser@example.com',
            'is_active' => true,
        ]));

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->postJson('/api/tenant/auth/login', [
                'username' => 'plainuser',
                'password' => 'password',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_email_login_with_wrong_password_fails_generically(): void
    {
        $this->withinTenant(fn () => User::factory()->create([
            'name' => 'Wrong Pass',
            'username' => 'wrongpass',
            'email' => 'wrongpass@example.com',
            'is_active' => true,
        ]));

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->postJson('/api/tenant/auth/login', [
                'username' => 'wrongpass@example.com',
                'password' => 'not-the-password',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }
}
