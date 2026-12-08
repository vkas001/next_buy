<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Central-tier management of tenant management-user company assignments.
 *
 * Mirrors Tenant\ManagementUserController's assignment endpoints, but is
 * callable by central administrators: the tenant is resolved and tenancy
 * initialized inside each action (before validation, so exists rules run
 * against the tenant database). Route parameters are explicit ints — no
 * implicit model binding, which would resolve against the wrong connection
 * before tenancy initializes.
 */
class CentralUserAssignmentController extends Controller
{
    /**
     * Dropdown sources for the assignment UI: tenant roles and active
     * companies.
     */
    public function options(string $tenantId): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $roles = Role::query()->orderBy('name')->get(['id', 'name']);
            $companies = Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Assignment options loaded',
                'data' => [
                    'roles' => $roles,
                    'companies' => $companies,
                ],
            ]);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => 'Failed to load assignment options: '.$e->getMessage()], 500);
        }
    }

    /**
     * All management users of the tenant with their company assignments.
     */
    public function managementUsers(string $tenantId): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $users = User::query()
                ->with(['companyAssignments.company', 'companyAssignments.role', 'roles.permissions', 'permissions'])
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'is_active' => (bool) $user->is_active,
                    'can_manage_all_companies' => (bool) $user->can_manage_all_companies,
                    'assignments' => $user->companyAssignments->map(fn (CompanyAssignment $a) => [
                        'company_id' => $a->company_id,
                        'company_name' => $a->company?->name,
                        'role_id' => $a->role_id,
                        'role' => $a->role?->name,
                    ]),
                ]);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Management users loaded',
                'data' => $users,
            ]);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json([
                'success' => false,
                'message' => 'Failed to load management users: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Grant (or re-grant with a different role) a company assignment.
     */
    public function assign(Request $request, string $tenantId, int $userId): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        // Initialize tenancy BEFORE validating: the exists rules must run
        // against the tenant companies/roles tables.
        tenancy()->initialize($tenant);

        try {
            if ($error = $this->validateAssignmentPayload($request, requiresCompanyId: true)) {
                tenancy()->end();

                return $error;
            }

            $user = User::findOrFail($userId);

            // A duplicate (user_id, company_id) insert updates the role,
            // matching the POST semantics of the tenant endpoint.
            $assignment = $user->companyAssignments()->updateOrCreate(
                ['company_id' => $request->integer('company_id')],
                ['role_id' => $request->integer('role_id')]
            );
            $granted = $assignment->wasRecentlyCreated;
            $assignment->load(['company', 'role']);

            AuditLogger::logEvent(
                'central',
                $granted ? 'company_assignment_granted' : 'company_assignment_updated',
                null,
                null,
                [],
                [
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'company_id' => $assignment->company_id,
                    'role_id' => $assignment->role_id,
                ]
            );

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Company assignment saved',
                'data' => [
                    'company_id' => $assignment->company_id,
                    'company_name' => $assignment->company?->name,
                    'role_id' => $assignment->role_id,
                    'role' => $assignment->role?->name,
                ],
            ], 201);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json([
                'success' => false,
                'message' => 'Failed to assign company: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Change the role held for an existing company assignment.
     */
    public function update(Request $request, string $tenantId, int $userId, int $companyId): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            if ($error = $this->validateAssignmentPayload($request, requiresCompanyId: false)) {
                tenancy()->end();

                return $error;
            }

            $user = User::findOrFail($userId);

            $assignment = $user->companyAssignments()
                ->where('company_id', $companyId)
                ->first();

            if (! $assignment) {
                tenancy()->end();

                return response()->json([
                    'success' => false,
                    'message' => 'The user is not assigned to this company.',
                ], 404);
            }

            $previousRoleId = $assignment->role_id;
            $assignment->update(['role_id' => $request->integer('role_id')]);
            // Eager-load while tenancy is initialized: lazy-loading after
            // tenancy()->end() would read the wrong (central) connection.
            $assignment->load(['company', 'role']);

            AuditLogger::logEvent(
                'central',
                'company_assignment_updated',
                null,
                null,
                ['role_id' => $previousRoleId],
                [
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'company_id' => $companyId,
                    'role_id' => $assignment->role_id,
                ]
            );

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Company assignment updated',
                'data' => [
                    'company_id' => $assignment->company_id,
                    'company_name' => $assignment->company?->name,
                    'role_id' => $assignment->role_id,
                    'role' => $assignment->role?->name,
                ],
            ]);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json([
                'success' => false,
                'message' => 'Failed to update company assignment: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Revoke a company assignment.
     */
    public function revoke(string $tenantId, int $userId, int $companyId): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $user = User::findOrFail($userId);

            $deleted = $user->companyAssignments()
                ->where('company_id', $companyId)
                ->delete();

            if (! $deleted) {
                tenancy()->end();

                return response()->json([
                    'success' => false,
                    'message' => 'The user is not assigned to this company.',
                ], 404);
            }

            AuditLogger::logEvent(
                'central',
                'company_assignment_revoked',
                null,
                null,
                [],
                [
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'company_id' => $companyId,
                ]
            );

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Company assignment revoked',
            ]);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json([
                'success' => false,
                'message' => 'Failed to revoke company assignment: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Validate the assignment payload against the tenant companies/roles
     * tables. Returns a 422 JSON error response when invalid, null otherwise.
     */
    private function validateAssignmentPayload(Request $request, bool $requiresCompanyId): ?JsonResponse
    {
        $rules = $requiresCompanyId
            ? [
                'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
                'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            ]
            : [
                'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        return null;
    }
}
