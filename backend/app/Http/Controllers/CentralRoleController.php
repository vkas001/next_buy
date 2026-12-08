<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\CentralRoleResource;
use App\Services\AccessControl\PermissionRegistry;
use App\Services\Api\QueryResolver;
use App\Traits\GuardsPermissionGrants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Throwable;

class CentralRoleController extends Controller
{
    use GuardsPermissionGrants;

    public function __construct(
        protected QueryResolver $queryResolver
    ) {}

    /**
     * List central (platform) roles with their permission counts.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Role::query();

        if ($this->queryResolver->wantsRbac($request)) {
            $query->with('permissions');
        }

        if ($search = $this->queryResolver->searchTerm($request)) {
            $query->where('name', 'like', "%{$search}%");
        }

        $query->orderBy('id');

        if ($this->queryResolver->wantsAllData($request)) {
            $roles = $query->get();
        } else {
            $roles = $query->paginate($request->integer('per_page', 20));
        }

        return response()->json([
            'success' => true,
            'data' => CentralRoleResource::collection($roles),
        ]);
    }

    /**
     * Show a single role with its permissions.
     */
    public function show(Request $request, Role $role): JsonResponse
    {
        if ($this->queryResolver->wantsRbac($request)) {
            $role->load('permissions');
        }

        return response()->json([
            'success' => true,
            'data' => new CentralRoleResource($role),
        ]);
    }

    /**
     * Create a role, optionally attaching permissions.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:roles,name',
            'guard_name' => 'sometimes|string|in:api',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|distinct',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $permissions = $request->input('permissions', []);

        try {
            $this->assertCanGrantPermissions($permissions);

            $role = Role::create([
                'name' => $request->string('name')->toString(),
                'guard_name' => $request->input('guard_name', 'api'),
            ]);

            if ($permissions) {
                $role->syncPermissions($permissions);
            }

            $this->auditGrant('central_role_created', Role::class, $role->id, [
                'role_id' => $role->id,
                'name' => $role->name,
                'permissions' => $permissions,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $role->load('permissions');
            }

            return response()->json([
                'success' => true,
                'message' => 'Role created.',
                'data' => new CentralRoleResource($role),
            ], 201);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Update a role's name or permissions.
     */
    public function update(Request $request, Role $role): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:255', "unique:roles,name,{$role->id}"],
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|distinct',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $permissions = $request->input('permissions');

        try {
            if ($permissions !== null) {
                $this->assertCanGrantPermissions($permissions);
            }

            if ($request->filled('name')) {
                $role->name = $request->string('name')->toString();
                $role->save();
            }

            if ($permissions !== null) {
                $role->syncPermissions($permissions);
            }

            $this->auditGrant('central_role_updated', Role::class, $role->id, [
                'role_id' => $role->id,
                'name' => $role->name,
                'permissions' => $permissions,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $role->load('permissions');
            }

            return response()->json([
                'success' => true,
                'message' => 'Role updated.',
                'data' => new CentralRoleResource($role),
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Delete a role, blocking the central super admin and roles in use.
     */
    public function destroy(Role $role): JsonResponse
    {
        if ($role->name === 'Central Super Admin') {
            return response()->json(['success' => false, 'message' => 'The Central Super Admin role cannot be deleted.'], 422);
        }

        if ($role->users()->exists()) {
            return response()->json(['success' => false, 'message' => 'Role is assigned to users and cannot be deleted.'], 422);
        }

        try {
            $this->auditGrant('central_role_deleted', Role::class, $role->id, [
                'role_id' => $role->id,
                'name' => $role->name,
            ]);

            $role->delete();

            return response()->json([
                'success' => true,
                'message' => 'Role deleted.',
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * Replace a role's permissions.
     */
    public function syncPermissions(Request $request, Role $role): JsonResponse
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

            $role->syncPermissions($permissions);

            $this->auditGrant('central_role_permissions_changed', Role::class, $role->id, [
                'role_id' => $role->id,
                'name' => $role->name,
                'permissions' => $permissions,
            ]);

            if ($this->queryResolver->wantsRbac($request)) {
                $role->load('permissions');
            }

            return response()->json([
                'success' => true,
                'message' => 'Permissions assigned.',
                'data' => new CentralRoleResource($role),
            ]);
        } catch (Throwable $e) {
            return $this->renderError($e);
        }
    }

    /**
     * List all persisted permissions (id, name, guard_name) for assignment UIs.
     */
    public function permissions(Request $request): JsonResponse
    {
        $query = Permission::query();

        if ($search = $this->queryResolver->searchTerm($request)) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->filled('guard_name')) {
            $query->where('guard_name', $request->string('guard_name')->toString());
        }

        $query->orderBy('name');

        $map = fn (Permission $permission) => [
            'id' => $permission->id,
            'name' => $permission->name,
            'guard_name' => $permission->guard_name,
            'created_at' => $permission->created_at?->toISOString(),
            'updated_at' => $permission->updated_at?->toISOString(),
        ];

        if ($this->queryResolver->wantsAllData($request)) {
            $data = $query->get()->map($map);
        } else {
            $data = $query->paginate($request->integer('per_page', 20))->through($map);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Expose the permission catalog for the RBAC creation UI.
     */
    public function registry(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => PermissionRegistry::grouped(),
            'all' => PermissionRegistry::all(),
        ]);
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
