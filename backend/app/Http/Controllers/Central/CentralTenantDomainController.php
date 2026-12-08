<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TenantController;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Tenant domain management (central admin).
 *
 * Split out of {@see TenantController}: these three
 * methods share no provisioning helpers, so the move is clean and does not
 * force helper duplication.
 */
class CentralTenantDomainController extends Controller
{
    public function add(Request $request, string $tenantId)
    {
        $validator = Validator::make($request->all(), [
            'domain' => 'required|string|max:255|unique:domains,domain',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($tenantId);
        $domain = $tenant->domains()->create(['domain' => $request->domain]);

        AuditLogger::logEvent('central', 'tenant_domain_added', null, null, [], [
            'tenant_id' => $tenantId,
            'domain' => $request->domain,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Domain added successfully',
            'data' => $domain,
        ], 201);
    }

    public function update(Request $request, string $tenantId, string $domainId)
    {
        $validator = Validator::make($request->all(), [
            'domain' => 'required|string|max:255|unique:domains,domain,'.$domainId,
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($tenantId);
        $domain = $tenant->domains()->findOrFail($domainId);

        $oldDomain = $domain->domain;
        $domain->update(['domain' => $request->domain]);

        AuditLogger::logEvent('central', 'tenant_domain_updated', null, null, ['domain' => $oldDomain], [
            'tenant_id' => $tenantId,
            'domain' => $request->domain,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Domain updated successfully',
            'data' => $domain,
        ]);
    }

    public function remove(string $tenantId, string $domainId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        $domain = $tenant->domains()->findOrFail($domainId);

        if ($tenant->domains()->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot remove the last domain. Add another domain first.',
            ], 422);
        }

        $domain->delete();

        AuditLogger::logEvent('central', 'tenant_domain_removed', null, null, [], [
            'tenant_id' => $tenantId,
            'domain' => $domain->domain,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Domain removed successfully',
        ]);
    }
}
