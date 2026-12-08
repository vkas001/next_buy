<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Reference-data API ownership coverage.
 *
 * Masters owns tax-categories, payment-methods, cash-denominations and
 * lookup-values under api/company/masters. Stock transaction types belong to
 * inventory (api/company/inventory/transaction-types) and voucher types to
 * accounting (api/company/accounting/voucher-types). Each group is gated by
 * its own module.enabled middleware plus the matching permission.
 *
 * The full company-scoped CRUD flows need a real MySQL company database
 * (company migration set uses MySQL-only DDL), so mirroring the inventory
 * precedent this test verifies route registration + middleware.
 *
 * @group masters
 */
class MastersModuleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_masters_routes_are_registered_under_the_module_prefix(): void
    {
        $expected = [
            'tax-categories.index',
            'tax-categories.store',
            'payment-methods.index',
            'payment-methods.destroy',
            'cash-denominations.index',
            'lookup-values.index',
            'lookup-values.store',
            'currencies.index',
            'currencies.show',
            'currencies.store',
            'currencies.update',
            'currencies.destroy',
            'currencies.exchange-rates',
            'currency-settings.index',
            'currency-settings.show',
            'currency-settings.store',
            'currency-settings.update',
            'currency-settings.destroy',
            'document-number-sequences.index',
            'document-number-sequences.show',
            'document-number-sequences.store',
            'document-number-sequences.update',
            'document-number-sequences.destroy',
            'document-templates.index',
            'document-templates.show',
            'document-templates.store',
            'document-templates.update',
            'document-templates.destroy',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }
    }

    public function test_masters_routes_gate_module_and_permission_middleware(): void
    {
        $route = Route::getRoutes()->getByName('payment-methods.store');

        $this->assertNotNull($route);
        $this->assertStringStartsWith('api/company/masters/', $route->uri());
        $this->assertContains('module.enabled:masters', $route->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $route->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $route->gatherMiddleware());
        $this->assertContains('permission:payment_method:create', $route->gatherMiddleware());
    }

    public function test_stock_transaction_types_are_registered_under_inventory(): void
    {
        $this->assertTrue(Route::getRoutes()->hasNamedRoute('transaction-types.index'));
        $this->assertTrue(Route::getRoutes()->hasNamedRoute('transaction-types.store'));

        $route = Route::getRoutes()->getByName('transaction-types.store');

        $this->assertNotNull($route);
        $this->assertStringStartsWith('api/company/inventory/', $route->uri());
        $this->assertContains('module.enabled:inventory', $route->gatherMiddleware());
        $this->assertContains('permission:transaction_type:create', $route->gatherMiddleware());
    }

    public function test_voucher_types_are_registered_under_accounting(): void
    {
        $this->assertTrue(Route::getRoutes()->hasNamedRoute('voucher-types.index'));
        $this->assertTrue(Route::getRoutes()->hasNamedRoute('voucher-types.store'));

        $route = Route::getRoutes()->getByName('voucher-types.store');

        $this->assertNotNull($route);
        $this->assertStringStartsWith('api/company/accounting/', $route->uri());
        $this->assertContains('module.enabled:accounting', $route->gatherMiddleware());
        $this->assertContains('permission:voucher_type:create', $route->gatherMiddleware());
    }
}
