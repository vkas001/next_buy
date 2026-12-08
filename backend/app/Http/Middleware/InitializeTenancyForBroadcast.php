<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initializes tenancy for the /broadcasting/auth request based on the channel
 * name being subscribed to.
 *
 * The `auth:api` guard resolves the user via App\Models\User, whose connection
 * switches to the per-tenant database only when tenancy is initialized. For
 * tenant-scoped private channels we must therefore bootstrap the correct tenant
 * before Passport resolves the bearer token, otherwise the user lookup would
 * hit the central database and fail.
 *
 * Central-admin channels (e.g. central.tenants) leave tenancy uninitialized so
 * Passport resolves the central administrator instead.
 *
 * Tenant-realm session channels (session.{tenantId}.{userId}) initialize
 * tenancy for the same reason — the subscribing user lives in that tenant's
 * database — while central-realm session channels (session.central.{userId})
 * stay on the central database.
 */
class InitializeTenancyForBroadcast
{
    public function __construct(protected Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $channelName = $this->normalizeChannelName((string) $request->input('channel_name'));

        if (preg_match('/^tenant\.(.+)$/', $channelName, $matches)) {
            $tenant = Tenant::find($matches[1]);

            if (! $tenant) {
                return $this->tenantNotFound($matches[1]);
            }

            $this->tenancy->initialize($tenant);
        }

        if (preg_match('/^session\.(.+)\.(\d+)$/', $channelName, $matches)) {
            $realm = $matches[1];

            if ($realm !== 'central') {
                // Company realm keys use the format "<tenant_id>_c<company_id>"
                // (SessionService::realm). Extract the bare tenant id.
                $tenantId = strstr($realm, '_c', true) ?: $realm;
                $tenant = Tenant::find($tenantId);

                if (! $tenant) {
                    return $this->tenantNotFound($tenantId);
                }

                $this->tenancy->initialize($tenant);
            }
        }

        return $next($request);
    }

    /**
     * Strip the Pusher channel prefix (private- / presence- / private-encrypted-)
     * so the underlying tenant-scoped channel name is matched.
     */
    protected function normalizeChannelName(string $channelName): string
    {
        foreach (['private-encrypted-', 'private-', 'presence-'] as $prefix) {
            if (str_starts_with($channelName, $prefix)) {
                return substr($channelName, strlen($prefix));
            }
        }

        return $channelName;
    }

    /**
     * @return JsonResponse
     */
    protected function tenantNotFound(string $tenantId)
    {
        return response()->json([
            'error' => 'Tenant not found',
            'message' => "No tenant found with id: {$tenantId}",
        ], 404);
    }
}
