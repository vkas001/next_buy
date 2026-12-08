<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Requests\StoreItemRequest;
use Ibiz\Modules\Inventory\Http\Requests\UpdateItemRequest;
use Ibiz\Modules\Inventory\Http\Resources\ItemResource;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ItemController extends Controller
{
    /**
     * List items for the active company with optional search and filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Item::query()
            ->with(['itemGroup', 'brand', 'itemType', 'taxCategory', 'defaultUnit', 'stockMasters']);

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('alias', 'like', "%{$search}%")
                    ->orWhere('print_name', 'like', "%{$search}%")
                    ->orWhere('hsn_code', 'like', "%{$search}%")
                    ->orWhere('sku_prefix', 'like', "%{$search}%");
            });
        }

        if ($request->filled('item_group_id')) {
            $query->where('item_group_id', $request->item_group_id);
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->filled('item_type_id')) {
            $query->where('item_type_id', $request->item_type_id);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $perPage = (int) $request->input('per_page', 20);

        $items = $query->orderBy('name')->paginate($perPage);

        return ItemResource::collection($items);
    }

    /**
     * Store a new item.
     */
    public function store(StoreItemRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            if (empty($data['slug']) && ! empty($data['name'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            if (empty($data['item_type_id'])) {
                $defaultType = ItemType::query()->orderBy('sort_order')->first();
                $data['item_type_id'] = $defaultType?->id;
            }

            $item = Item::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Item created successfully',
                'data' => new ItemResource($item->load(['itemGroup', 'brand', 'itemType', 'taxCategory', 'defaultUnit', 'stockMasters'])),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create item', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create item: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific item.
     */
    public function show(string $id): ItemResource
    {
        $item = Item::with(['itemGroup', 'brand', 'itemType', 'taxCategory', 'defaultUnit', 'stockMasters'])
            ->findOrFail($id);

        return new ItemResource($item);
    }

    /**
     * Update an item.
     */
    public function update(UpdateItemRequest $request, string $id): JsonResponse
    {
        $item = Item::findOrFail($id);

        try {
            $data = $request->validated();

            if (array_key_exists('slug', $data) && empty($data['slug']) && ! empty($data['name'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            $item->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Item updated successfully',
                'data' => new ItemResource($item->load(['itemGroup', 'brand', 'itemType', 'taxCategory', 'defaultUnit', 'stockMasters'])),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update item', ['item_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update item: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete an item.
     */
    public function destroy(string $id): JsonResponse
    {
        $item = Item::findOrFail($id);

        try {
            $item->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete item', ['item_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete item: '.$e->getMessage(),
            ], 500);
        }
    }
}
