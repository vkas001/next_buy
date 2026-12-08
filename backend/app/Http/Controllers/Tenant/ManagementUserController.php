<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreManagementUserRequest;
use App\Http\Requests\Tenant\UpdateManagementUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\CompanyAssignment;
use App\Models\User;
use App\Services\Auth\SessionService;
use App\Services\Tenancy\CompanyContextResolver;
use App\Services\Tenancy\ManagementCompanyMirrorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Management-user CRUD for the tenant.
 *
 * Management users live in the tenant DB without a company_id; company access
 * is granted through company_assignments carrying a Spatie role per company.
 * Every assignment also keeps a token-only company-DB mirror identity in sync
 * (see v2-management-company-access-design.md).
 */
class ManagementUserController extends Controller
{
    public function __construct(
        protected ManagementCompanyMirrorService $mirrorService,
    ) {}

    /**
     * Dropdown sources for the assignment UI: tenant Spatie roles and active
     * companies.
     */
    public function options(): JsonResponse
    {
        $roles = Role::query()->orderBy('name')->get(['id', 'name']);
        $companies = Company::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'success' => true,
            'data' => [
                'roles' => $roles,
                'companies' => $companies,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $search = (string) $request->query('search', '');

        $users = User::query()
            // Lean list projection: only what the table needs. Permissions are
            // omitted (they are not shown in the list and would run a query per
            // row); the show endpoint returns the full resource.
            ->with(['companyAssignments.company', 'companyAssignments.role', 'roles'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->has('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'can_manage_all_companies' => (bool) $user->can_manage_all_companies,
                'roles' => $user->roles->pluck('name')->all(),
                'assignments' => $user->companyAssignments->map(fn (CompanyAssignment $a) => [
                    'company_id' => $a->company_id,
                    'company_name' => $a->company?->name,
                    'role_id' => $a->role_id,
                    'role' => $a->role?->name,
                ])->values()->all(),
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
            ])->values()->all(),
        ]);
    }

    public function store(StoreManagementUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $assignments = (array) ($validated['assignments'] ?? []);
        unset($validated['assignments']);

        if (($validated['can_manage_all_companies'] ?? false) && ! $this->actorIsTenantOwner($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Only a tenant owner can grant all-companies access.',
            ], 403);
        }

        $validated['is_active'] = $validated['is_active'] ?? true;
        $validated['can_manage_all_companies'] = $validated['can_manage_all_companies'] ?? false;

        try {
            // User + inline assignments are one atomic unit. Password is written
            // in plaintext and the User model's `hashed` cast hashes it once.
            $user = DB::transaction(function () use ($validated, $assignments) {
                $user = User::create($validated);

                foreach ($assignments as $assignment) {
                    $user->companyAssignments()->create([
                        'company_id' => $assignment['company_id'],
                        'role_id' => $assignment['role_id'],
                    ]);
                }

                return $user;
            });

            $this->withMirrorSync(fn () => $this->mirrorService->syncAssignments($user));

            return response()->json([
                'success' => true,
                'message' => 'Management user created',
                'data' => new UserResource($user->fresh(['companyAssignments.role', 'roles', 'permissions'])),
            ], 201);
        } catch (Throwable $e) {
            Log::error('Failed to create management user', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create the management user. Please try again.',
            ], 500);
        }
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $user->load(['companyAssignments.company', 'companyAssignments.role', 'roles.permissions', 'permissions']);

        return response()->json([
            'success' => true,
            'data' => [
                ...(new UserResource($user))->toArray($request),
                'assignments' => $user->companyAssignments->map(fn (CompanyAssignment $a) => [
                    'company_id' => $a->company_id,
                    'company_name' => $a->company?->name,
                    'role_id' => $a->role_id,
                    'role' => $a->role?->name,
                ]),
            ],
        ]);
    }

    public function update(UpdateManagementUserRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();

        // Only a tenant owner may change the all-companies bypass, and nobody
        // may escalate it onto themselves.
        if (array_key_exists('can_manage_all_companies', $validated) && ! $this->actorIsTenantOwner($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Only a tenant owner can change all-companies access.',
            ], 403);
        }

        if (($validated['can_manage_all_companies'] ?? false) === true
            && $request->user()?->id === $user->id
            && ! $user->can_manage_all_companies) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot grant all-companies access to yourself.',
            ], 403);
        }

        if (($validated['is_active'] ?? null) === false && $request->user()?->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot deactivate your own account.',
            ], 409);
        }

        try {
            if (($validated['password'] ?? null) !== null) {
                // The `hashed` cast hashes once — never pre-hash here.
                $user->forceFill(['password' => $validated['password']])->save();
                unset($validated['password']);
            }

            $user->update(array_filter(
                $validated,
                fn ($value) => $value !== null,
                ARRAY_FILTER_USE_BOTH
            ));

            // Keep company mirrors in step with the user's active flag.
            if (array_key_exists('is_active', $validated)) {
                $this->withMirrorSync(fn () => (bool) $validated['is_active']
                    ? $this->mirrorService->syncAssignments($user)
                    : $this->mirrorService->disableAll($user));
            }

            return response()->json([
                'success' => true,
                'message' => 'Management user updated',
                'data' => new UserResource($user->fresh(['roles', 'permissions'])),
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to update management user', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update the management user. Please try again.',
            ], 500);
        }
    }

    /**
     * Deactivate (soft-disable) — audit history is preserved.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()?->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot deactivate your own account.',
            ], 409);
        }

        // Never lock the tenant out: refuse to deactivate the last active user
        // who can still manage users.
        if ($user->is_active
            && $user->getAllPermissions()->pluck('name')->contains('users:view')
            && ! $this->otherActiveManagersExist($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot deactivate the last user who can manage users.',
            ], 409);
        }

        try {
            $user->update(['is_active' => false]);

            // Deactivation must end live access: drop sessions and tokens.
            try {
                app(SessionService::class)->revokeAllForUser(
                    (int) $user->id,
                    (string) tenancy()->tenant?->id,
                    true
                );
            } catch (Throwable $e) {
                Log::warning('Failed to revoke sessions on management user deactivation', ['error' => $e->getMessage()]);
            }

            $this->withMirrorSync(fn () => $this->mirrorService->disableAll($user));

            return response()->json([
                'success' => true,
                'message' => 'Management user deactivated',
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to deactivate management user', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to deactivate the management user. Please try again.',
            ], 500);
        }
    }

    public function assignCompany(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);

        $assignment = $user->companyAssignments()->updateOrCreate(
            ['company_id' => $validated['company_id']],
            ['role_id' => $validated['role_id']]
        );
        $assignment->load(['company', 'role']);

        $this->withMirrorSync(fn () => $this->mirrorService->ensure(
            $user,
            (int) $assignment->company_id,
            (string) tenancy()->tenant?->id,
            $assignment->role,
        ));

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
    }

    public function updateAssignment(Request $request, User $user, int $companyId): JsonResponse
    {
        $validated = $request->validate([
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);

        $assignment = $user->companyAssignments()
            ->where('company_id', $companyId)
            ->first();

        if (! $assignment) {
            return response()->json([
                'success' => false,
                'message' => 'The user is not assigned to this company.',
            ], 404);
        }

        $assignment->update(['role_id' => $validated['role_id']]);
        $assignment->load('role');

        $this->withMirrorSync(fn () => $this->mirrorService->ensure(
            $user,
            (int) $assignment->company_id,
            (string) tenancy()->tenant?->id,
            $assignment->role,
        ));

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
    }

    public function revokeAssignment(User $user, int $companyId): JsonResponse
    {
        $deleted = $user->companyAssignments()
            ->where('company_id', $companyId)
            ->delete();

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'The user is not assigned to this company.',
            ], 404);
        }

        $this->withMirrorSync(fn () => $this->mirrorService->disable(
            $user,
            $companyId,
            (string) tenancy()->tenant?->id,
        ));

        return response()->json([
            'success' => true,
            'message' => 'Company assignment revoked',
        ]);
    }

    /**
     * A tenant owner is a user who already holds all-companies access, or a
     * Super Admin.
     */
    protected function actorIsTenantOwner(Request $request): bool
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return false;
        }

        return (bool) $actor->can_manage_all_companies || $actor->hasRole('Super Admin');
    }

    /**
     * True when some other active user can still manage users.
     */
    protected function otherActiveManagersExist(User $exclude): bool
    {
        return User::query()
            ->whereKeyNot($exclude->id)
            ->where('is_active', true)
            ->permission('users:view')
            ->exists();
    }

    /**
     * Run a company-mirror sync without letting a company-DB failure fail the
     * tenant-tier write, and always clear the activated company context so it
     * does not leak into the rest of the request.
     */
    protected function withMirrorSync(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning('Company mirror sync failed', ['error' => $e->getMessage()]);
        } finally {
            try {
                app(CompanyContextResolver::class)->clear();
            } catch (Throwable) {
                // Context may never have been activated.
            }
        }
    }
}
