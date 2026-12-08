<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Http\Requests\PostStockMovementRequest;
use Ibiz\Modules\Inventory\Http\Resources\StockMovementResource;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class StockMovementController extends Controller
{
    public function __construct(
        protected StockMovementService $stockMovementService
    ) {}

    /**
     * List stock movement ledger entries with optional filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = StockTransaction::query()
            ->with(['item', 'itemUnit', 'stockBatch', 'stockTransactionType']);

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        if ($request->filled('reference_type')) {
            $query->where('reference_type', $request->input('reference_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('transaction_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhereHas('item', function ($iq) use ($search): void {
                        $iq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        $movements = $query->orderByDesc('transaction_date')->paginate($perPage);

        return StockMovementResource::collection($movements);
    }

    /**
     * Post a stock movement through the central StockMovementService (R3).
     *
     * This is the single write path for quantity changes — no other endpoint
     * may mutate a stock master.
     */
    public function store(PostStockMovementRequest $request): JsonResponse
    {
        try {
            $transaction = $this->stockMovementService->postMovement($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Stock movement posted successfully',
                'data' => new StockMovementResource($transaction->load([
                    'item', 'itemUnit', 'stockBatch', 'stockTransactionType',
                ])),
            ], 201);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to post stock movement', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to post stock movement: '.$e->getMessage(),
            ], 500);
        }
    }
}
