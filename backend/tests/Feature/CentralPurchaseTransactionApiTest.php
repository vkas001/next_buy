<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\User;
use Ibiz\Modules\PaymentGateway\Models\AppModulePurchase;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Central purchase transactions are derived from real module purchases
 * (GET /api/central/purchase-transactions).
 */
class CentralPurchaseTransactionApiTest extends TenantTestCase
{
    private string $centralToken;

    private function actingAsCentralAdmin(): void
    {
        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-pur-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);

        Permission::firstOrCreate(['name' => 'purchase_transactions:view', 'guard_name' => 'api']);
        $centralAdmin->givePermissionTo('purchase_transactions:view');

        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();
        $this->centralToken = $token->accessToken;
    }

    public function test_lists_module_purchases(): void
    {
        $this->actingAsCentralAdmin();

        $module = AppModule::create([
            'key' => 'demo-addon',
            'display_name' => 'Demo Add-on',
            'component_name' => 'DemoAddon',
            'realms' => ['company'],
        ]);

        AppModulePurchase::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'gateway_definition_key' => 'khalti',
            'gateway_reference' => 'KH-123',
            'price' => 1500,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'purchased_at' => now(),
        ]);

        $response = $this->withToken($this->centralToken)
            ->getJson('/api/central/purchase-transactions');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $row = $response->json('data.0');
        $this->assertSame('KH-123', $row['transaction_reference']);
        $this->assertSame('addon', $row['transaction_type']);
        $this->assertSame(1500, $row['amount']);
        $this->assertSame('khalti', $row['payment_method']);
        $this->assertSame('paid', $row['payment_status']);
        $this->assertSame('completed', $row['transaction_status']);
        $this->assertSame('Demo Add-on', $row['package_name']);
    }

    public function test_payment_status_filter(): void
    {
        $this->actingAsCentralAdmin();

        $module = AppModule::create([
            'key' => 'demo-addon-2',
            'display_name' => 'Demo Add-on 2',
            'component_name' => 'DemoAddon2',
            'realms' => ['company'],
        ]);

        AppModulePurchase::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'gateway_definition_key' => 'esewa',
            'price' => 900,
            'billing_cycle' => 'monthly',
            'status' => 'pending',
        ]);

        $this->withToken($this->centralToken)
            ->getJson('/api/central/purchase-transactions?payment_status=pending')
            ->assertStatus(200)
            ->assertJsonPath('data.0.payment_status', 'pending');

        $this->withToken($this->centralToken)
            ->getJson('/api/central/purchase-transactions?payment_status=paid')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
