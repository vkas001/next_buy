<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reset the Spatie permission cache at the start of every request.
 *
 * `CacheTenancyBootstrapper` is disabled (the database cache store cannot tag),
 * so Spatie's `spatie.permission.cache` is a single global key shared by the
 * central, tenant and company databases — all of which use the `api` guard. A
 * list cached while serving one context makes `hasPermissionTo()` fail in
 * another even though the rows exist (classic multi-DB bleed; reproduced on a
 * seeded tenant admin: DB had the permissions, the check returned false until
 * the cache was flushed).
 *
 * Forgetting here (before any `permission:` middleware runs) forces each
 * request to rebuild the cache from its own connection, while still caching
 * repeated checks within the request.
 */
class ResetPermissionCache
{
    public function handle(Request $request, Closure $next): Response
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $next($request);
    }
}
