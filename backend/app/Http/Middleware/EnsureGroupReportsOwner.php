<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Group consolidated reports are strictly tenant-owner territory: only
 * management users holding can_manage_all_companies may read cross-company
 * figures. Non-owners receive a generic 403.
 */
class EnsureGroupReportsOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! (bool) $user->can_manage_all_companies) {
            return response()->json([
                'success' => false,
                'error' => 'forbidden',
                'message' => 'You do not have access to group reports.',
            ], 403);
        }

        return $next($request);
    }
}
