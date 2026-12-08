<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Ibiz\Modules\Setup\Models\BranchAssignment;
use Ibiz\Modules\Setup\Models\CompanyUser;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Employee branch scope (company side): syncs the branch allowlist for a
 * company employee, plus the all-branches bypass flag.
 *
 * Operates on the company database (requires active company context).
 */
class BranchAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
        ]);

        /** @var CompanyUser $employee */
        $employee = CompanyUser::query()->findOrFail($validated['user_id']);

        return response()->json([
            'success' => true,
            'data' => [
                'can_manage_all_branches' => (bool) $employee->can_manage_all_branches,
                'branches' => $employee->branchAssignments()->with('branch')->get()->map(
                    fn (BranchAssignment $assignment) => [
                        'id' => $assignment->branch_id,
                        'name' => $assignment->branch?->name,
                    ]
                ),
            ],
        ]);
    }

    /**
     * Replace an employee's branch allowlist wholesale, scoped to a company.
     *
     * Company-explicit variant of `sync`: the employee lives in the company's
     * database, and the company being managed may differ from the active
     * company context (e.g. an admin managing company A while the shell's
     * X-Company-ID points at company B). The company connection is activated
     * from the route parameter, never from the active header.
     *
     * Body: { can_manage_all_branches: bool, branch_ids: int[] }
     */
    public function syncForCompany(Request $request, int $companyId, int $userId): JsonResponse
    {
        $tenant = tenancy()->tenant;

        $company = Company::query()->find($companyId);
        if (! $company) {
            return response()->json([
                'success' => false,
                'message' => 'Company not found.',
            ], 404);
        }

        $validated = $request->validate([
            'can_manage_all_branches' => ['required', 'boolean'],
            'branch_ids' => ['required_unless:can_manage_all_branches,true', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')],
        ]);

        try {
            app(CompanyDatabaseManager::class)
                ->setCompanyConnection($companyId, $tenant->id);
            config(['tenant.company_id' => $companyId]);

            /** @var CompanyUser $employee */
            $employee = CompanyUser::on('company')->findOrFail($userId);

            $employee->update([
                'can_manage_all_branches' => $validated['can_manage_all_branches'],
            ]);

            // The pivot is replaced wholesale â€” it is an allowlist, never merged.
            $employee->branchAssignments()->delete();
            if (! ($validated['can_manage_all_branches'] ?? false)) {
                foreach (($validated['branch_ids'] ?? []) as $branchId) {
                    BranchAssignment::create([
                        'user_id' => $employee->id,
                        'branch_id' => $branchId,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Branch assignments updated',
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update branch assignments: '.$e->getMessage(),
            ], 500);
        }
    }
}

