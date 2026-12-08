<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Models\AppModule;
use App\Models\CentralCompanyDomain;
use App\Models\Company;
use App\Models\InstalledAppModule;
use App\Models\User;
use App\Services\Tenancy\CompanyContextResolver;
use Closure;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Services\SignatureService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

/**
 * Bootstraps the integrations module + a real sqlite company database for the
 * company-tier integration tests (mirrors the website harness).
 */
trait InteractsWithIntegrationsCompany
{
    protected AppModule $integrationsModule;

    protected function installIntegrationsModule(): void
    {
        $this->integrationsModule = AppModule::create([
            'key' => 'integrations',
            'module_key' => 'integrations',
            'display_name' => 'Integrations',
            'component_name' => 'IntegrationsAdmin',
            'realms' => ['central', 'company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['integration_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->integrationsModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/integrations/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function registerCompanyDomain(string $domain, ?Company $company = null): CentralCompanyDomain
    {
        return CentralCompanyDomain::create([
            'tenant_id' => $this->tenant->id,
            'company_id' => ($company ?? $this->company)->id,
            'domain' => $domain,
        ]);
    }

    protected function createBranch(int $companyId, string $name = 'Main Branch'): int
    {
        return (int) DB::connection('company')->table('branches')->insertGetId([
            'name' => $name,
            'is_active' => true,
            'is_main' => true,
            'is_warehouse' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createDevice(int $companyId, string $secret, array $attributes = []): IntegrationDevice
    {
        return $this->onCompany($companyId, fn (): IntegrationDevice => IntegrationDevice::create(array_merge([
            'definition_key' => 'generic_webhook',
            'name' => 'Webhook Device',
            'external_id' => 'device-'.$companyId,
            'mode' => 'push',
            'status' => 'active',
            'secret_encrypted' => $secret,
            'key_prefix' => substr($secret, 0, 8),
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: string, 1: string} [signature, raw body]
     */
    protected function signPayload(IntegrationDevice $device, string $secret, array $payload, ?string $timestamp = null): array
    {
        $timestamp ??= (string) time();
        $body = (string) json_encode($payload);

        $signature = app(SignatureService::class)->sign((string) $device->id, $timestamp, $body, $secret);

        return [$signature, $body];
    }

    /**
     * Issue a signed device ingest request against a host.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postSignedDevice(
        string $host,
        IntegrationDevice $device,
        string $secret,
        array $payload,
        int|string|null $deviceId = null,
        ?string $timestamp = null,
    ): TestResponse {
        $timestamp ??= (string) time();
        $body = (string) json_encode($payload);
        $signature = app(SignatureService::class)->sign((string) ($deviceId ?? $device->id), $timestamp, $body, $secret);

        return $this->call('POST', 'http://'.$host.'/api/company/integrations/ingest/attendance', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_DEVICE_ID' => (string) ($deviceId ?? $device->id),
            'HTTP_X_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNATURE' => $signature,
        ], $body);
    }

    protected function onCompany(int $companyId, Closure $callback): mixed
    {
        return $this->withinTenant(function () use ($companyId, $callback): mixed {
            app(CompanyContextResolver::class)->resolve($companyId);

            try {
                return $callback();
            } finally {
                app(CompanyContextResolver::class)->clear();
            }
        });
    }

    protected function createUserWithRole(Role $role, string $username): array
    {
        return $this->withinTenant(function () use ($role, $username): array {
            $user = User::factory()->create([
                'name' => $username,
                'username' => $username,
                'email' => $username.'@example.test',
                'is_active' => true,
            ]);

            $user->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $role->id,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$token->accessToken, $user];
        });
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function withCompanyToken(string $token, ?Company $company = null): static
    {
        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) ($company ?? $this->company)->id)
            ->withToken($token);
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
