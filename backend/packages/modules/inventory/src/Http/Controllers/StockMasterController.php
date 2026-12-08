<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Resources\StockMasterResource;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMasterController extends Controller
{
    /**
     * List stock master summaries with optional filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = StockMaster::query()->with(['item', 'itemUnit', 'itemVariant']);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->boolean('low_stock')) {
            $query->whereNotNull('reorder_level')
                ->where('reorder_level', '>', 0)
                ->whereColumn('available_quantity', '<=', 'reorder_level');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('item', function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $masters = $query->orderBy('id')->paginate($perPage);

        return StockMasterResource::collection($masters);
    }

    /**
     * Show a single stock master.
     */
    public function show(string $id): StockMasterResource
    {
        $master = StockMaster::with(['item', 'itemUnit', 'itemVariant'])
            ->findOrFail($id);

        return new StockMasterResource($master);
    }

    /**
     * Low-stock / reorder report.
     */
    public function lowStock(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = StockMaster::query()
            ->with(['item', 'itemUnit', 'itemVariant'])
            ->whereHas('item', function ($q): void {
                $q->where('track_inventory', true);
            })
            ->whereNotNull('reorder_level')
            ->where('reorder_level', '>', 0)
            ->whereColumn('available_quantity', '<=', 'reorder_level');

        $masters = $query->orderBy('id')->paginate($perPage);

        return StockMasterResource::collection($masters);
    }

    /**
     * Stock masters are never created directly — quantity changes flow through
     * the StockMovementService. Retained for API completeness but intentionally
     * unsupported.
     */
    public function store(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Stock masters cannot be created directly. Post a stock movement instead.',
        ], 405);
    }
}
