<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\Auth\SessionService;
use App\Services\Tenancy\CompanyContextResolver;
use App\Services\Tenancy\ManagementCompanyMirrorService;
use Ibiz\Modules\Setup\Models\Branch;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Entry points for a management user entering / switching companies.
 *
 * activate() is the canonical switch path: it verifies the caller holds a
 * company_assignments row (or the tenant-owner bypass), binds the assignment's
 * Spatie role as the effective role, activates the company database context,
 * and echoes back the company + role for the frontend OS context.
 */
class CompanyAccessController extends Controller
{
    public function __construct(
        protected CompanyContextResolver $companyContextResolver,
        protected ManagementCompanyMirrorService $mirrorService,
        protected SessionService $sessions,
    ) {}

    /**
     * Companies the caller may enter (active only), with their role each.
     */
    public function assigned(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->can_manage_all_companies) {
            // Tenant owners may enter every active company.
            $assignments = Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'category'])
                ->map(fn (Company $company) => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'category' => $company->category,
                    'role' => 'Super Admin',
                ])
                ->values()
                ->all();
        } else {
            $assignments = $user->companyAssignments()
                ->join('companies', 'companies.id', '=', 'company_assignments.company_id')
                ->join('roles', 'roles.id', '=', 'company_assignments.role_id')
                ->where('companies.is_active', true)
                ->orderBy('companies.name')
                ->get([
                    'company_assignments.company_id as id',
                    'companies.name',
                    'companies.category',
                    'company_assignments.role_id',
                    'roles.name as role',
                ])
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'category' => $row->category,
                    'role_id' => (int) $row->role_id,
                    'role' => $row->role,
                ])
                ->values()
                ->all();
        }

        return response()->json([
            'success' => true,
            'data' => $assignments,
        ]);
    }

    /**
     * Activate a company context for the caller. Rejects unassigned and
     * inactive companies.
     */
    public function activate(Request $request, int $companyId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $companyActive = Company::query()
            ->whereKey($companyId)
            ->where('is_active', true)
            ->exists();

        if (! $companyActive) {
            return response()->json([
                'success' => false,
                'error' => 'company_inactive',
                'message' => 'This company is inactive and cannot be entered.',
            ], 403);
        }

        $assignment = $user->companyAssignments()
            ->where('company_id', $companyId)
            ->first();

        if (! $assignment && ! $user->can_manage_all_companies) {
            return response()->json([
                'success' => false,
                'error' => 'company_access_denied',
                'message' => 'You are not assigned to this company.',
            ], 403);
        }

        $assignmentRole = $assignment?->role()->first();

        // Tenant owners (no assignment row) enter any company as Super Admin —
        // map that role onto the company DB by name, exactly like an assignment.
        $effectiveRole = $assignmentRole;

        if ($effectiveRole === null && $user->can_manage_all_companies) {
            $effectiveRole = Role::query()->where('name', 'Super Admin')->first();
        }

        $tenantId = (string) tenancy()->tenant?->id;

        // Create/refresh the company-DB mirror and mint a company-scoped token
        // for it. Company requests then run as that CompanyUser, so company-tier
        // RBAC (not a transient tenant role) is authoritative.
        try {
            $mirror = $this->mirrorService->ensure($user, $companyId, $tenantId, $effectiveRole);
        } catch (Throwable $e) {
            Log::warning('Management-user company mirror activation failed', [
                'user_id' => $user->id,
                'company_id' => $companyId,
                'error' => $e->getMessage(),
            ]);

            $this->companyContextResolver->clear();

            return response()->json([
                'success' => false,
                'error' => 'company_context_unavailable',
                'message' => 'The company workspace is unavailable because its database could not be activated.',
            ], 422);
        }

        $token = $this->sessions->issueToken(
            $mirror,
            $tenantId,
            [
                'device_label' => 'Management company entry',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
            $companyId,
            'management_company:tenant:'.$tenantId.':company:'.$companyId.':actor:'.$user->id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Company context activated.',
            'data' => [
                'id' => $companyId,
                'name' => Company::query()->whereKey($companyId)->value('name'),
                'category' => Company::query()->whereKey($companyId)->value('category'),
                // Echo only what was actually resolved/bound — never claim a
                // role when no effective role could be determined.
                'role_id' => $effectiveRole?->id,
                'role' => $effectiveRole?->name,
                // Company-realm identity: the mirror token + its company-DB
                // roles/permissions. The frontend uses the token for company
                // requests and hydrates app gating from these permissions.
                'token' => $token,
                'token_type' => 'Bearer',
                'roles' => $mirror->getRoleNames()->values(),
                'permissions' => $mirror->getAllPermissions()->pluck('name')->values(),
                'user' => [
                    'id' => $mirror->id,
                    'name' => $mirror->name,
                    'username' => $mirror->username,
                    'email' => $mirror->email,
                    'can_manage_all_branches' => (bool) $mirror->can_manage_all_branches,
                ],
                // Branches the caller may operate in within this company.
                // Management users manage all branches; employees are limited
                // to their branch allowlist (see tenant-users design §11.4).
                'assigned_branches' => $this->assignedBranchesFor($user, $companyId),
            ],
        ]);
    }

    /**
     * Branches the user may enter within the activated company.
     *
     * Management users are company-wide â€” they may operate in every active
     * branch. Employees (CompanyUser) are limited to their branch_assignments
     * allowlist, or every branch when can_manage_all_branches is set.
     *
     * @return array<int, array{id: int, name: string}>
     */
    protected function assignedBranchesFor(User $user, int $companyId): array
    {
        // The company database may be unreachable/not-yet-provisioned (e.g.
        // partial setup or offline company DB) â€” degrade to an empty list
        // instead of failing the activate call.
        try {
            $allActiveBranches = fn (): array => Branch::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Branch $branch) => [
                    'id' => (int) $branch->id,
                    'name' => $branch->name,
                ])
                ->values()
                ->all();

            if (! $user instanceof CompanyUser || $user->can_manage_all_branches) {
                return $allActiveBranches();
            }

            return $user->branchAssignments()
                ->with('branch')
                ->get()
                ->filter(fn ($assignment) => $assignment->branch !== null && (bool) $assignment->branch->is_active)
                ->map(fn ($assignment) => [
                    'id' => (int) $assignment->branch_id,
                    'name' => $assignment->branch->name,
                ])
                ->values()
                ->all();
        } catch (Throwable $e) {
            Log::warning('Failed to resolve assigned branches on company activation', [
                'company_id' => $companyId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }
}
