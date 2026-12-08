<?php

namespace Tests\Feature;

use Tests\TestCase;

class PaymentGatewayRoutesTest extends TestCase
{
    public function test_tenant_payment_gateway_routes_are_registered_under_the_api_prefix(): void
    {
        $router = app('router');
        $routes = $router->getRoutes();

        $expected = [
            'payment-gateway.module.catalog' => 'api/tenant/payment-gateway/modules',
            'payment-gateway.module.purchase' => 'api/tenant/payment-gateway/modules/{module}/purchase',
            'payment-gateway.module.purchases' => 'api/tenant/payment-gateway/purchases',
            'payment-gateway.module.renew' => 'api/tenant/payment-gateway/purchases/{purchase}/renew',
        ];

        foreach ($expected as $name => $uri) {
            $route = $routes->getByName($name);

            $this->assertNotNull($route, "Route [{$name}] is not registered.");
            $this->assertSame($uri, $route->uri(), "Route [{$name}] has the wrong URI.");
        }
    }
}
