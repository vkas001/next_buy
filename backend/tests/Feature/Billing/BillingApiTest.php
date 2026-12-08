<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

/**
 * Billing module HTTP surface (bill sundry types, discount structures/rules).
 */
class BillingApiTest extends TenantTestCase
{
    public function test_billing_routes_are_registered(): void
    {
        $names = [
            'billing.bill-sundry-types.index',
            'billing.bill-sundry-types.store',
            'billing.bill-sundry-types.update',
            'billing.bill-sundry-types.destroy',
            'billing.discount-structures.index',
            'billing.discount-structures.store',
            'billing.discount-rules.index',
            'billing.discount-rules.store',
        ];

        foreach ($names as $name) {
            $this->assertTrue(Route::has($name), "Missing billing route [{$name}].");
        }
    }

    public function test_billing_routes_require_authentication(): void
    {
        $headers = ['X-Tenant-ID' => $this->tenant->id];

        $this->withHeaders($headers)->getJson('/api/company/billing/bill-sundry-types')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/billing/discount-structures')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/billing/discount-rules')->assertStatus(401);
    }
}
