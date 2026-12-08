<?php

namespace App\Http\Controllers\Tenant\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Accounting\StoreAccountGroupRequest;
use App\Http\Requests\Tenant\Accounting\UpdateAccountGroupRequest;
use App\Http\Resources\AccountGroupResource;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class AccountGroupController extends Controller
{
    /**
     * List account groups for the tenant (shared chart of accounts).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = AccountGroup::query()->with('parent');

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->search.'%')
                    ->orWhere('code', 'like', '%'.$request->search.'%')
                    ->orWhere('alias', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->has('group_nature')) {
            $query->where('group_nature', $request->group_nature);
        }

        if ($request->boolean('with_trashed')) {
            $query->withTrashed();
        }

        $perPage = $request->integer('per_page', 20);
        $groups = $query->orderBy('path')->orderBy('display_order')->paginate($perPage);

        return AccountGroupResource::collection($groups);
    }

    /**
     * Store a new account group.
     */
    public function store(StoreAccountGroupRequest $request): JsonResponse
    {
        try {
            $group = AccountGroup::create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Account group created',
                'data' => new AccountGroupResource($group),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create account group', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create the account group. Please try again.',
            ], 500);
        }
    }

    /**
     * Show a specific account group.
     */
    public function show(string $id): AccountGroupResource
    {
        $group = AccountGroup::withTrashed()->with('parent')->findOrFail($id);

        return new AccountGroupResource($group);
    }

    /**
     * Update an account group.
     */
    public function update(UpdateAccountGroupRequest $request, string $id): JsonResponse
    {
        $group = AccountGroup::findOrFail($id);

        try {
            $group->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Account group updated',
                'data' => new AccountGroupResource($group),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update account group', ['group_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update the account group. Please try again.',
            ], 500);
        }
    }

    /**
     * Delete an account group (soft delete). Blocked if it still has children
     * or directly-assigned accounts.
     */
    public function destroy(string $id): JsonResponse
    {
        $group = AccountGroup::findOrFail($id);

        if ($group->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System account groups cannot be deleted.',
            ], 409);
        }

        if ($group->children()->withTrashed()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete a group that still has child groups.',
            ], 409);
        }

        if ($group->accounts()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete a group that still has accounts assigned.',
            ], 409);
        }

        try {
            $group->delete();

            return response()->json([
                'success' => true,
                'message' => 'Account group deleted',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete account group', ['group_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to delete the account group. Please try again.',
            ], 500);
        }
    }
}
