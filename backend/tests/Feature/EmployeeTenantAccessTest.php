<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureNotEmployee;
use App\Models\User;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\Request;
use Tests\TestCase;

class EmployeeTenantAccessTest extends TestCase
{
    public function test_employee_user_is_rejected(): void
    {
        $request = Request::create('/api/tenant/companies', 'GET');
        $request->setUserResolver(fn () => new CompanyUser);

        $response = (new EnsureNotEmployee)->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('employee_token_not_allowed', $response->getData(true)['error']);
    }

    public function test_management_user_passes(): void
    {
        $request = Request::create('/api/tenant/companies', 'GET');
        $request->setUserResolver(fn () => new User);

        $response = (new EnsureNotEmployee)->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_management_mirror_company_user_passes(): void
    {
        // A management user in the company workspace authenticates as a mirror
        // CompanyUser (management_user_id set) — not an employee.
        $request = Request::create('/api/tenant/companies', 'GET');
        $request->setUserResolver(fn () => new CompanyUser(['management_user_id' => 7]));

        $response = (new EnsureNotEmployee)->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_company_management_routes_are_guarded_against_employees(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes());

        $companies = $routes->first(fn ($route) => $route->uri() === 'api/tenant/companies'
            && in_array('GET', $route->methods(), true));

        $this->assertNotNull($companies, 'The tenant companies route was not found.');
        $this->assertContains('reject.employee', $companies->gatherMiddleware());

        $users = $routes->first(fn ($route) => $route->uri() === 'api/tenant/users'
            && in_array('GET', $route->methods(), true));

        $this->assertNotNull($users, 'The tenant users route was not found.');
        $this->assertContains('reject.employee', $users->gatherMiddleware());
    }
}
