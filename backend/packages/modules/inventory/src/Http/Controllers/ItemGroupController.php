<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Requests\StoreItemGroupRequest;
use Ibiz\Modules\Inventory\Http\Requests\UpdateItemGroupRequest;
use Ibiz\Modules\Inventory\Http\Resources\ItemGroupResource;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class ItemGroupController extends Controller
{
    /**
     * List item groups for the active company with optional search.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ItemGroup::query();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('alias', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        $perPage = (int) $request->input('per_page', 20);

        $groups = $query->ordered()->paginate($perPage);

        return ItemGroupResource::collection($groups);
    }

    /**
     * Store a new item group.
     */
    public function store(StoreItemGroupRequest $request): JsonResponse
    {
        try {
            $group = ItemGroup::create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Item group created successfully',
                'data' => new ItemGroupResource($group),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create item group', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create item group: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific item group.
     */
    public function show(string $id): ItemGroupResource
    {
        $group = ItemGroup::findOrFail($id);

        return new ItemGroupResource($group);
    }

    /**
     * Update an item group.
     */
    public function update(UpdateItemGroupRequest $request, string $id): JsonResponse
    {
        $group = ItemGroup::findOrFail($id);

        try {
            $group->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Item group updated successfully',
                'data' => new ItemGroupResource($group),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update item group', ['item_group_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update item group: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete an item group.
     */
    public function destroy(string $id): JsonResponse
    {
        $group = ItemGroup::findOrFail($id);

        try {
            $group->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item group deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete item group', ['item_group_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete item group: '.$e->getMessage(),
            ], 500);
        }
    }
}
