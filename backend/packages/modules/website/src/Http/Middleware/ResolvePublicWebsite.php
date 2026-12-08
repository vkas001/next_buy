<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Middleware;

use Closure;
use Ibiz\Modules\Website\Services\PublicWebsiteResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the public website host to its company and activates the company
 * connection before any controller runs. Unknown or unbound hosts (and hosts
 * whose company does not have the module enabled) get one neutral 404 shape
 * with no tenant/company information.
 *
 * This is the dedicated public availability check for plan §2.3 — the public
 * route group intentionally does NOT use `auth:api` or `module.enabled`.
 */
class ResolvePublicWebsite
{
    public function __construct(
        protected PublicWebsiteResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $resolved = $this->resolver->resolveFromRequest($request);

        if ($resolved === null) {
            return response()->json([
                'error' => 'not_found',
                'message' => 'Not found.',
            ], 404);
        }

        $request->attributes->set('website_tenant', $resolved['tenant']);
        $request->attributes->set('website_company', $resolved['company']);
        $request->attributes->set('website_company_id', $resolved['company_id']);

        return $next($request);
    }
}
