<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures an active company context exists before a learning operation runs.
 *
 * Learning data is company-tier (`CompanyScoped`): without
 * `config('tenant.company_id')` the models fall back to the tenant connection
 * and query non-existent `learn_*` tables. Learning data is company-scoped but
 * not branch/fiscal-year scoped, so only the company is required.
 */
class RequireCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            return $next($request);
        }

        $companyId = $request->attributes->get('tenant_company_id')
            ?? config('tenant.company_id');

        if (! $companyId) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => [
                    'company_id' => ['A company context is required for learning operations.'],
                ],
            ], 422);
        }

        return $next($request);
    }
}
