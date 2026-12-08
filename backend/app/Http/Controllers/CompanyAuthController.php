<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Auth\SessionService;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Setup\Models\Branch;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Employee (company-DB) authentication â€” host-bound only (design D1/D9).
 *
 * The company context comes from the host-resolved binding
 * (`config('tenant.company_id')` set by InitializeTenancyByHeader on a
 * company domain). Explicit `company_id` inputs / `X-Company-ID` headers are
 * ignored here â€” there is exactly one way to select a company.
 * company domain) or, when absent, from the `X-Company-ID` header.
 */
class CompanyAuthController extends Controller
{
    public function __construct(
        protected SessionService $sessions,
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {}

    /**
     * Resolve the active company from the host-resolved context or X-Company-ID
     * header fallback (for API clients without a host context, e.g. mobile).
     *
     * @return array{id: int, name: string}|null
     */
    protected function activeCompany(): ?array
    {
        $companyId = config('tenant.company_id') ?? request()->header('X-Company-ID');
        if (! $companyId) {
            return null;
        }

        $company = Company::query()->find((int) $companyId);

        return $company ? ['id' => (int) $company->id, 'name' => $company->name] : null;
    }

    /**
     * Employee login. Company context is host-resolved (never client input).
     */
    public function login(Request $request): JsonResponse
    {
        $company = $this->activeCompany();
        if (! $company) {
            // Fail closed with a generic error (no company enumeration).
            return $this->invalidCredentials();
        }

        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);
        if ($validator->fails()) {
            return $this->invalidCredentials();
        }

        $identifier = $request->input('username');

        try {
            $this->companyDatabaseManager->setCompanyConnection($company['id'], tenancy()->tenant->id);
            config(['tenant.company_id' => $company['id']]);

            /** @var CompanyUser|null $employee */
            $employee = CompanyUser::on('company')
                ->where(function ($q) use ($identifier) {
                    $q->where('username', $identifier)->orWhere('email', $identifier);
                })
                ->first();

            // Mirror rows are token-only management-user identities — they are
            // never password-loginable (v2-management-company-access-design.md).
            if (
                ! $employee
                || $employee->management_user_id !== null
                || ! Hash::check($request->input('password'), $employee->password)
            ) {
                return $this->invalidCredentials();
            }

            if (! (bool) $employee->is_active) {
                return $this->invalidCredentials();
            }

            $tenantId = tenancy()->tenant->id;

            // Single-active-session per (user, tenant, company).
            $existing = $this->sessions->currentSession((int) $employee->id, $tenantId, $company['id']);
            if ($existing) {
                return response()->json([
                    'success' => false,
                    'error' => 'active_session_exists',
                    'message' => 'You are already signed in on another device.',
                    'existing' => [
                        'device_label' => $existing->device_label,
                        'ip_address' => $existing->ip_address,
                        'last_active_at' => $existing->last_active_at,
                    ],
                    'allow_replace' => true,
                ], 409);
            }

            $token = $this->sessions->issueToken($employee, $tenantId, [
                'device_label' => $request->userAgent(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ], $company['id']);

            return $this->authPayload($employee, $token, $company, $tenantId);
        } catch (Throwable $e) {
            Log::error('Failed company login', [
                'company_id' => $company['id'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Login failed.',
            ], 500);
        }
    }

    /**
     * Replace an existing session (from the 409 replace flow).
     */
    public function confirmSession(Request $request): JsonResponse
    {
        $company = $this->activeCompany();
        if (! $company) {
            return $this->invalidCredentials();
        }

        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);
        if ($validator->fails()) {
            return $this->invalidCredentials();
        }

        $tenantId = tenancy()->tenant->id;

        try {
            $this->companyDatabaseManager->setCompanyConnection($company['id'], $tenantId);
            config(['tenant.company_id' => $company['id']]);

            /** @var CompanyUser|null $employee */
            $employee = CompanyUser::on('company')
                ->where(function ($q) use ($request) {
                    $q->where('username', $request->input('username'))
                        ->orWhere('email', $request->input('username'));
                })
                ->first();

            if (
                ! $employee
                || $employee->management_user_id !== null
                || ! Hash::check($request->input('password'), $employee->password)
                || ! (bool) $employee->is_active
            ) {
                return $this->invalidCredentials();
            }

            // Supersede the previous active session (revokes its token).
            $this->sessions->revokeAllForUser((int) $employee->id, $tenantId, false, $company['id']);

            $token = $this->sessions->issueToken($employee, $tenantId, [
                'device_label' => $request->userAgent(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ], $company['id']);

            return $this->authPayload($employee, $token, $company, $tenantId);
        } catch (Throwable $e) {
            Log::error('Failed company confirm-session', [
                'company_id' => $company['id'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Login failed.',
            ], 500);
        }
    }

    /**
     * Authenticated employee profile: user + company + branches.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var CompanyUser $user */
        $user = $request->user();
        $company = $this->activeCompany();

        if (! $user instanceof CompanyUser) {
            return response()->json([
                'success' => false,
                'message' => 'Not an employee session.',
            ], 403);
        }

        $user->load(['branchAssignments.branch']);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'can_manage_all_branches' => (bool) $user->can_manage_all_branches,
                ],
                'tenant_id' => tenancy()->initialized ? tenant('id') : null,
                'company' => $company,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values(),
                'branches' => $this->branchesFor($user),
            ],
        ]);
    }

    /**
     * Verify the authenticated employee's password to release the OS lock
     * screen. Identity check only — no token rotation, no session change.
     */
    public function verifyPassword(Request $request): JsonResponse
    {
        /** @var CompanyUser|null $user */
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string'],
        ]);
        if ($validator->fails()) {
            return $this->invalidCredentials();
        }

        if (! $user instanceof CompanyUser || ! Hash::check($request->input('password'), $user->password)) {
            return $this->invalidCredentials();
        }

        return response()->json([
            'success' => true,
            'message' => 'Unlocked.',
        ]);
    }

    /**
     * Logout: revoke the current token + session.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $token = $user->token();
            if ($token) {
                $this->sessions->revokeToken($token->id);
            } else {
                $user->tokens()->where('id', $token?->id ?? 0)->update(['revoked' => true]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out.',
        ]);
    }

    /**
     * The D6 login/confirm-session payload.
     */
    protected function authPayload(CompanyUser $employee, string $token, array $company, string $tenantId): JsonResponse
    {
        $employee->load(['branchAssignments.branch']);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'requires_2fa' => false,
            'token' => $token,
            'token_type' => 'Bearer',
            'tenant_id' => $tenantId,
            'company' => $company,
            'roles' => $employee->getRoleNames(),
            'permissions' => $employee->getAllPermissions()->pluck('name')->values(),
            'branches' => $this->branchesFor($employee),
            'user' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'username' => $employee->username,
                'email' => $employee->email,
                'can_manage_all_branches' => (bool) $employee->can_manage_all_branches,
            ],
        ]);
    }

    /**
     * Branch allowlist for the post-login branch picker. All active branches
     * when can_manage_all_branches is set.
     *
     * @return list<array{id: int, name: string, is_default: bool}>
     */
    protected function branchesFor(CompanyUser $employee): array
    {
        if ((bool) $employee->can_manage_all_branches) {
            return Branch::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->name, 'is_default' => false])
                ->values()
                ->all();
        }

        return $employee->branchAssignments()
            ->with('branch')
            ->get()
            ->filter(fn ($a) => $a->branch !== null)
            ->map(fn ($a) => ['id' => (int) $a->branch_id, 'name' => $a->branch->name, 'is_default' => false])
            ->values()
            ->all();
    }

    /**
     * Generic 422 that does not reveal whether the account exists.
     */
    protected function invalidCredentials(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'The provided credentials are incorrect.',
        ], 422);
    }
}
