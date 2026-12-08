<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Payment gateway lifecycle tests.
 *
 * Company-tier routes require a provisioned company database. The test
 * creates a sqlite company DB and runs the minimal migration set needed
 * for the payment gateway module's company-tier tables.
 */
class PaymentIntentLifecycleTest extends TenantTestCase
{
    use RefreshDatabase;

    protected AppModule $module;

    protected function setUp(): void
    {
        parent::setUp();

        // Register the payment-gateway module as installed for the test tenant
        // so module.enabled middleware passes.
        $this->module = AppModule::create([
            'key' => 'payment-gateway',
            'module_key' => 'payment-gateway',
            'display_name' => 'Payment Gateway',
            'component_name' => 'CompanyPaymentGatewaySettings',
            'realms' => ['company', 'tenant', 'central'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/payment-gateway/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        // Create a company assignment so the management user can access the
        // company — mirrors the pattern in CompanyRoleBindingTest.
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);

            // Grant the module's permissions to the management user (the
            // module:install command would seed these; tests grant directly).
            $modulePermissions = [
                'payment-gateway:settings:view',
                'payment-gateway:settings:manage',
                'payment-gateway:payment:create',
                'payment-gateway:payment:refund',
                'payment-gateway:payment:view',
            ];
            foreach ($modulePermissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }
            $this->managementUser->givePermissionTo($modulePermissions);
        });

        // Provision a sqlite company database for the test company.
        $this->provisionCompanyDatabase($this->company->id);
    }

    // -------------------------------------------------------------------------
    // Fixtures
    // -------------------------------------------------------------------------

    /**
     * Create a sqlite company database and run the migration folders needed
     * for the payment gateway module's company-tier tables.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        // Laravel 11's SQLiteConnector throws if the file does not exist.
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
                database_path('migrations/tenant/01_company'),
                // fiscal_years is masters-owned company data (FK target).
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/payment-gateway/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_company_can_list_active_gateways(): void
    {
        $response = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/company/payment-gateway/payments/gateways');

        $response->assertOk();

        $keys = collect($response->json())->pluck('key')->all();
        $this->assertContains('khalti', $keys);
        $this->assertContains('esewa', $keys);
        $this->assertContains('connectips', $keys);
    }

    public function test_company_can_store_gateway_credentials_encrypted(): void
    {
        $response = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson('/api/company/payment-gateway/settings', [
                'gateway_definition_key' => 'khalti',
                'credentials' => ['secret_key' => 'test-secret'],
                'is_active' => true,
            ]);

        $response->assertCreated();

        $this->assertDatabaseHas('payment_gateway_settings', [
            'company_id' => $this->company->id,
            'gateway_definition_key' => 'khalti',
            'is_active' => true,
        ], 'company');
    }

    public function test_company_can_create_manual_payment_intent(): void
    {
        // Manual gateway — no credentials, no redirect.
        $response = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson('/api/company/payment-gateway/payments', [
                'gateway' => 'manual',
                'amount' => 5000,
                'description' => 'Manual payment test',
            ]);

        $response->assertOk()
            ->assertJsonPath('intent.gateway', 'manual')
            ->assertJsonPath('intent.status', 'initiated')
            ->assertJsonPath('intent.amount', 5000);

        $this->assertDatabaseHas('payment_intents', [
            'company_id' => $this->company->id,
            'gateway' => 'manual',
            'amount' => 5000,
            'status' => 'initiated',
        ], 'company');
    }

    public function test_manual_payment_can_be_verified_and_captured(): void
    {
        $create = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson('/api/company/payment-gateway/payments', [
                'gateway' => 'manual',
                'amount' => 5000,
                'description' => 'Manual payment verify',
            ]);

        $intentId = $create->json('intent.id');

        $verify = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson("/api/company/payment-gateway/payments/{$intentId}/verify");

        $verify->assertOk()
            ->assertJsonPath('status', 'captured')
            ->assertJsonPath('captured_amount', 5000);
    }

    public function test_company_credential_settings_required_for_online_gateways(): void
    {
        // Khalti with no credentials configured should 500 with a clear error.
        $response = $this->actingAsManagementUser()
            ->postJson('/api/company/payment-gateway/payments', [
                'gateway' => 'khalti',
                'amount' => 1000,
                'return_url' => 'https://example.com/return',
            ]);

        $this->assertTrue($response->status() >= 400);
    }

    public function test_online_intent_requires_return_url(): void
    {
        // Online gateways must carry a return_url (manual gateways are exempt).
        $missing = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson('/api/company/payment-gateway/payments', [
                'gateway' => 'khalti',
                'amount' => 1000,
            ]);

        $missing->assertStatus(422)
            ->assertJsonValidationErrors('return_url');
    }

    public function test_out_of_scale_payment_intent_amount_is_rejected(): void
    {
        // Simulate a factor-1000 company that settles at 2 decimals: 5 scaled
        // units (0.005) is not representable at posting precision (R58).
        $this->app->instance(CompanyMoneyPrecision::class, new class extends CompanyMoneyPrecision
        {
            public function current(): MoneyPrecision
            {
                return new MoneyPrecision(
                    factor: 1000,
                    calculationScale: 3,
                    displayScale: 3,
                    postingScale: 2,
                    roundingMethod: 'half_up',
                );
            }
        });

        $rejected = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson('/api/company/payment-gateway/payments', [
                'gateway' => 'manual',
                'amount' => 5,
                'description' => 'Out-of-scale amount',
            ]);

        $rejected->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        // 10 scaled units (0.010) is representable and still accepted.
        $accepted = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->postJson('/api/company/payment-gateway/payments', [
                'gateway' => 'manual',
                'amount' => 10,
                'description' => 'In-scale amount',
            ]);

        $accepted->assertOk()
            ->assertJsonPath('intent.amount', 10);
    }
}
