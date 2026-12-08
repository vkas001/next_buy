<?php

namespace Tests\Feature;

use App\Http\Controllers\TenantController;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TenantTestCase;

/**
 * Audit M2 regression coverage: provisioning resolves the admin by username
 * ONLY — an unrelated account that merely holds the target email must never
 * be adopted (its password would be overwritten during provisioning).
 */
class ProvisionAdminResolutionTest extends TenantTestCase
{
    public function test_foreign_email_holder_is_never_adopted_for_provisioning(): void
    {
        $this->withinTenant(function () {
            User::create([
                'name' => 'Unrelated User',
                'username' => 'otheradmin',
                'email' => 'acme_admin@tenant.local',
                'password' => Hash::make('keep-me-777'),
            ]);
        });

        $this->withinTenant(function () {
            try {
                $this->resolveProvisioningAdmin('newadmin', 'acme_admin@tenant.local');
                $this->fail('Expected the foreign-email collision to be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('admin_email', $exception->errors());
            }

            // The unrelated account is untouched.
            $unrelated = User::query()->where('username', 'otheradmin')->first();
            $this->assertNotNull($unrelated);
            $this->assertTrue(Hash::check('keep-me-777', $unrelated->password));
        });
    }

    public function test_username_match_wins_even_when_email_differs(): void
    {
        $userId = 0;

        $this->withinTenant(function () use (&$userId) {
            $existing = User::create([
                'name' => 'Existing Admin',
                'username' => 'realadmin',
                'email' => 'original@tenant.local',
                'password' => Hash::make('original-pass'),
            ]);
            $userId = $existing->id;
        });

        $resolved = $this->withinTenant(function () {
            return $this->resolveProvisioningAdmin('realadmin', 'replacement@tenant.local');
        });

        $this->assertNotNull($resolved);
        $this->assertSame($userId, $resolved->id);
    }

    public function test_unknown_username_with_free_email_resolves_to_null(): void
    {
        $resolved = $this->withinTenant(function () {
            return $this->resolveProvisioningAdmin('brandnew', 'free@tenant.local');
        });

        $this->assertNull($resolved);
    }

    private function resolveProvisioningAdmin(string $username, string $email): ?User
    {
        $method = new ReflectionMethod(TenantController::class, 'resolveProvisioningAdmin');
        $method->setAccessible(true);

        return $method->invoke(app(TenantController::class), $username, $email);
    }
}
