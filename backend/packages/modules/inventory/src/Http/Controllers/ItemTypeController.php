<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Requests\StoreItemTypeRequest;
use Ibiz\Modules\Inventory\Http\Requests\UpdateItemTypeRequest;
use Ibiz\Modules\Inventory\Http\Resources\ItemTypeResource;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ItemTypeController extends Controller
{
    /**
     * List item types for the active company with optional search.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ItemType::query();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $perPage = (int) $request->input('per_page', 20);

        $types = $query->orderBy('sort_order')->orderBy('name')->paginate($perPage);

        return ItemTypeResource::collection($types);
    }

    /**
     * Store a new item type.
     */
    public function store(StoreItemTypeRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            if (empty($data['slug']) && ! empty($data['name'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            $type = ItemType::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Item type created successfully',
                'data' => new ItemTypeResource($type),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create item type', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create item type: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific item type.
     */
    public function show(string $id): ItemTypeResource
    {
        $type = ItemType::findOrFail($id);

        return new ItemTypeResource($type);
    }

    /**
     * Update an item type.
     */
    public function update(UpdateItemTypeRequest $request, string $id): JsonResponse
    {
        $type = ItemType::findOrFail($id);

        try {
            $data = $request->validated();

            if (array_key_exists('slug', $data) && empty($data['slug']) && ! empty($data['name'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            $type->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Item type updated successfully',
                'data' => new ItemTypeResource($type),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update item type', ['item_type_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update item type: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete an item type.
     */
    public function destroy(string $id): JsonResponse
    {
        $type = ItemType::findOrFail($id);

        try {
            $type->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item type deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete item type', ['item_type_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete item type: '.$e->getMessage(),
            ], 500);
        }
    }
}
