<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Requests\StoreItemUnitRequest;
use Ibiz\Modules\Inventory\Http\Requests\UpdateItemUnitRequest;
use Ibiz\Modules\Inventory\Http\Resources\ItemUnitResource;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class ItemUnitController extends Controller
{
    /**
     * List item units for the active company with optional filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ItemUnit::query();

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('is_main')) {
            $query->where('is_main', $request->boolean('is_main'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        $perPage = (int) $request->input('per_page', 20);

        $units = $query->orderBy('item_id')->orderBy('is_main', 'desc')->paginate($perPage);

        return ItemUnitResource::collection($units);
    }

    /**
     * Store a new item unit.
     */
    public function store(StoreItemUnitRequest $request): JsonResponse
    {
        try {
            $unit = ItemUnit::create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Item unit created successfully',
                'data' => new ItemUnitResource($unit),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create item unit', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create item unit: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific item unit.
     */
    public function show(string $id): ItemUnitResource
    {
        $unit = ItemUnit::findOrFail($id);

        return new ItemUnitResource($unit);
    }

    /**
     * Update an item unit.
     */
    public function update(UpdateItemUnitRequest $request, string $id): JsonResponse
    {
        $unit = ItemUnit::findOrFail($id);

        try {
            $unit->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Item unit updated successfully',
                'data' => new ItemUnitResource($unit),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update item unit', ['item_unit_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update item unit: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete an item unit.
     */
    public function destroy(string $id): JsonResponse
    {
        $unit = ItemUnit::findOrFail($id);

        try {
            $unit->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item unit deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete item unit', ['item_unit_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete item unit: '.$e->getMessage(),
            ], 500);
        }
    }
}
