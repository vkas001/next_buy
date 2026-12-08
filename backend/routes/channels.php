<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check for authenticated users accessing the channel.
|
*/

// Company-scoped channel — only users belonging to the company can listen
Broadcast::channel('company.{companyId}', function ($user, $companyId) {
    return (int) $user->company_id === (int) $companyId;
});

// Tenant-scoped channel — only users belonging to the tenant can listen.
// Tenancy is initialized to the channel's tenant by the
// InitializeTenancyForBroadcast middleware before auth resolves the user, so
// an authenticated user here is, by construction, a user of that tenant.
Broadcast::channel('tenant.{tenantId}', function ($user, $tenantId) {
    return tenancy()->initialized && (string) tenancy()->tenant?->id === (string) $tenantId;
});

// Central admin channel — only central administrators can listen.
// The InitializeTenancyForBroadcast middleware leaves tenancy uninitialized for
// non-tenant channels, so Passport resolves the user against the central DB
// (a central admin). Tenant users arrive here with tenancy already initialized.
Broadcast::channel('central.tenants', function ($user) {
    return ! tenancy()->initialized;
});

// User-scoped notification channel — only the user themselves can listen.
// The InitializeTenancyForBroadcast middleware leaves tenancy as the request
// established it, so this guard compares against the resolved tenant user.
Broadcast::channel('user.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

// Session-state channel — notifies a signed-in client when its session is
// superseded/revoked (single-active-session rule). The realm is "central" for
// platform admins (tenancy stays uninitialized) or a tenant id (tenancy was
// initialized to that tenant by InitializeTenancyForBroadcast). Only the
// matching user in the matching realm may listen.
Broadcast::channel('session.{realm}.{userId}', function ($user, $realm, $userId) {
    if ($realm === 'central') {
        return ! tenancy()->initialized && (int) $user->id === (int) $userId;
    }

    // Realm format is "{tenantId}" or "{tenantId}_c{companyId}" for employee sessions.
    // Extract the bare tenant id (before _c) to match against tenancy()->tenant->id.
    $tenantIdFromRealm = strstr($realm, '_c', true) ?: $realm;

    return tenancy()->initialized
        && (string) tenancy()->tenant?->id === $tenantIdFromRealm
        && (int) $user->id === (int) $userId;
});
