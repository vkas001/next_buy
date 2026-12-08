<?php

namespace App\Http\Middleware;

use Closure;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reject company-user (employee) tokens on tenant-management routes.
 *
 * Employee tokens carry a `company_id` and are re-bound to a CompanyUser by
 * {@see EnsureTokenTenantMatches}. Tenant-tier management resources (companies,
 * management users, branch assignments, …) are for management users only, so a
 * genuine employee token must not reach them — even when the company-side role
 * happens to hold the matching permission (company DB Super Admin is seeded
 * with every registry permission, including `company:view`).
 *
 * Management users who enter a company workspace also authenticate as a
 * CompanyUser, but as a *mirror* row (`management_user_id` set). Those are NOT
 * employees and must keep access, so only rows with a null `management_user_id`
 * are rejected.
 *
 * Must run after `ensure.token.tenant.matches` so the user has been re-bound.
 */
class EnsureNotEmployee
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof CompanyUser && $user->management_user_id === null) {
            return response()->json([
                'success' => false,
                'error' => 'employee_token_not_allowed',
                'message' => 'This resource is not available to company users.',
            ], 403);
        }

        return $next($request);
    }
}
