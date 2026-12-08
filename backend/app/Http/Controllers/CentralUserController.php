<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\CentralUserResource;
use App\Models\CentralUser;
use App\Services\Api\QueryResolver;
use App\Services\Auth\SessionService;
use App\Traits\GuardsPermissionGrants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Throwable;

class CentralUserController extends Controller
{
    use GuardsPermissionGrants;

    public function __construct(
        protected QueryResolver $queryResolver
    ) {}

    /**
     * List central (platform) users with their roles and direct permissions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = CentralUser::query();

        if ($search = $this->queryResolver->searchTerm($request)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($this->queryResolver->wantsRbac($request)) {
            $query->with('roles:id,name', 'roles.permissions', 'permissions:id,name');
        }

        $query->orderBy('id');

        if ($this->queryResolver->wantsAllData($request)) {
            $users = $query->get();
        } else {
            $users = $query->paginate($request->integer('per_page', 20));
        }

        return response()->json([
            'success' => true,
            'data' => CentralUserResource::collection($users),
        ]);
    }

    /**
     * Show a single central user with roles and direct permissions.
     */
    public function show(Request $request, CentralUser $user): JsonResponse
    {
        if ($this->queryResolver->wantsRbac($request)) {
            $user->load('roles:id,name', 'roles.permissions', 'permissions:id,name');
        }

        return response()->json([
            'success' => true,
            'data' => new CentralUserResource($user),
        ]);
    }

    /**
     * Create a central user, optionally attaching roles and direct permissions.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => 'required|string|min:8',
            'roles' => 'nullable|array',
            'roles.*' => 'string|distinct',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|distinct',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $roles = $request->input('roles', []);
        $permissions = $request->input('permissions', []);

        try {
            $this->assertCanGrantRoles($roles);
            $this->assertCanGrantPermissions($permissions);

            $user = CentralUser::create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => Hash::make($request->string('password')->toString()),
                'is_active' => true,
            ]);

            if ($roles) {
                $user->syncRoles($roles);
            }

            if ($permissions) {
                $user->syncPermissions($permissions);
            }

            $this->auditGrant('central_user_created', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'email' => $user->email,
                'roles' => $roles,
                'permissions' => $permissions,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $user->load('roles:id,name', 'roles.permissions', 'permissions:id,name');
            }

            return response()->json([
                'success' => true,
                'message' => 'Central user created.',
                'data' => new CentralUserResource($user),
            ], 201);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Update a central user's profile, roles, or direct permissions.
     */
    public function update(Request $request, CentralUser $user): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'is_active' => 'nullable|boolean',
            'roles' => 'nullable|array',
            'roles.*' => 'string|distinct',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|distinct',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $roles = $request->input('roles');
        $permissions = $request->input('permissions');

        try {
            if ($roles !== null) {
                $this->assertCanGrantRoles($roles);
            }

            if ($permissions !== null) {
                $this->assertCanGrantPermissions($permissions);
            }

            $user->forceFill($request->only('name', 'email', 'is_active'))->save();

            if ($request->filled('password')) {
                $user->password = Hash::make($request->string('password')->toString());
                $user->save();
            }

            if ($roles !== null) {
                $user->syncRoles($roles);
            }

            if ($permissions !== null) {
                $user->syncPermissions($permissions);
            }

            $this->auditGrant('central_user_updated', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'email' => $user->email,
                'roles' => $roles,
                'permissions' => $permissions,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $user->load('roles:id,name', 'roles.permissions', 'permissions:id,name');
            }

            return response()->json([
                'success' => true,
                'message' => 'Central user updated.',
                'data' => new CentralUserResource($user),
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Deactivate a central user (soft-delete) and revoke their tokens.
     */
    public function destroy(CentralUser $user): JsonResponse
    {
        if ($user->id === auth('api')->id()) {
            return response()->json(['success' => false, 'message' => 'You cannot deactivate your own account.'], 422);
        }

        try {
            $user->is_active = false;
            $user->save();
            $user->tokens()->update(['revoked' => true]);

            try {
                app(SessionService::class)->revokeAllForUser((int) $user->id, null, true);
            } catch (Throwable $e) {
                // session cleanup is best-effort
            }

            $this->auditGrant('central_user_deactivated', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'email' => $user->email,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Central user deactivated and tokens revoked.',
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Toggle a central user's active status.
     */
    public function toggleStatus(Request $request, CentralUser $user): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'is_active' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $active = $request->boolean('is_active');

        if (! $active && $user->id === auth('api')->id()) {
            return response()->json(['success' => false, 'message' => 'You cannot deactivate your own account.'], 422);
        }

        try {
            $user->is_active = $active;
            $user->save();

            if (! $active) {
                $user->tokens()->update(['revoked' => true]);

                try {
                    app(SessionService::class)->revokeAllForUser((int) $user->id, null, true);
                } catch (Throwable $e) {
                    // session cleanup is best-effort
                }
            }

            $this->auditGrant('central_user_status_changed', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'is_active' => $active,
            ]);

            return response()->json([
                'success' => true,
                'message' => $active ? 'Central user activated.' : 'Central user deactivated.',
                'data' => ['is_active' => $active],
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Admin-initiated password reset for a central user.
     */
    public function resetPassword(Request $request, CentralUser $user): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string|min:8',
            'revoke_tokens' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $user->password = Hash::make($request->string('password')->toString());
            $user->save();

            if ($request->boolean('revoke_tokens', false)) {
                $user->tokens()->update(['revoked' => true]);

                try {
                    app(SessionService::class)->revokeAllForUser((int) $user->id, null, true);
                } catch (Throwable $e) {
                    // session cleanup is best-effort
                }
            }

            $this->auditGrant('central_user_password_reset', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'revoked_tokens' => $request->boolean('revoke_tokens', false),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password reset successfully.',
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Replace a central user's roles.
     */
    public function assignRoles(Request $request, CentralUser $user): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'roles' => 'required|array',
            'roles.*' => 'string|distinct',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $roles = $request->input('roles');

        try {
            $this->assertCanGrantRoles($roles);

            $user->syncRoles($roles);

            $this->auditGrant('central_user_roles_changed', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'roles' => $roles,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $user->load('roles:id,name', 'roles.permissions', 'permissions:id,name');
            }

            return response()->json([
                'success' => true,
                'message' => 'Roles assigned.',
                'data' => new CentralUserResource($user),
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Replace a central user's direct permissions.
     */
    public function syncPermissions(Request $request, CentralUser $user): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'permissions' => 'required|array',
            'permissions.*' => 'string|distinct',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $permissions = $request->input('permissions');

        try {
            $this->assertCanGrantPermissions($permissions);

            $user->syncPermissions($permissions);

            $this->auditGrant('central_user_permissions_changed', CentralUser::class, $user->id, [
                'user_id' => $user->id,
                'permissions' => $permissions,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $user->load('roles:id,name', 'roles.permissions', 'permissions:id,name');
            }

            return response()->json([
                'success' => true,
                'message' => 'Permissions assigned.',
                'data' => new CentralUserResource($user),
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Assert the actor may grant the union of permissions carried by the given roles.
     *
     * @param  array<int, string>  $roleNames
     */
    protected function assertCanGrantRoles(array $roleNames): void
    {
        if (! $roleNames) {
            return;
        }

        $names = Role::whereIn('name', $roleNames)
            ->with('permissions')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()
            ->values()
            ->all();

        $this->assertCanGrantPermissions($names);
    }

    /**
     * Render a caught exception as a JSON error.
     */
    protected function renderError(Throwable $e): JsonResponse
    {
        $status = method_exists($e, 'getStatusCode') && $e->getStatusCode() ? $e->getStatusCode() : 500;

        return response()->json([
            'success' => false,
            'message' => $status === 500 ? 'An error occurred: '.$e->getMessage() : $e->getMessage(),
        ], $status);
    }
}
