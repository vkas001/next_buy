<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Http\Requests\StoreStockAdjustmentRequest;
use Ibiz\Modules\Inventory\Http\Resources\StockAdjustmentResource;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Stock\StockAdjustment;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class StockAdjustmentController extends Controller
{
    public function __construct(
        protected StockMovementService $stockMovementService
    ) {}

    /**
     * List stock adjustments.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = StockAdjustment::query()->with(['items.item', 'items.itemUnit', 'items.itemVariant']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('adjustment_type')) {
            $query->where('adjustment_type', $request->input('adjustment_type'));
        }

        $adjustments = $query->orderByDesc('id')->paginate($perPage);

        return StockAdjustmentResource::collection($adjustments);
    }

    /**
     * Store a draft stock adjustment with nested items.
     */
    public function store(StoreStockAdjustmentRequest $request): JsonResponse
    {
        try {
            $adjustment = DB::connection('company')->transaction(function () use ($request): StockAdjustment {
                $adjustment = StockAdjustment::create([
                    'adjustment_number' => $this->generateAdjustmentNumber(),
                    'adjustment_date' => $request->input('adjustment_date', now()->toDateString()),
                    'adjustment_type' => $request->input('adjustment_type'),
                    'reason' => $request->input('reason'),
                    'reason_description' => $request->input('reason_description'),
                    'status' => 'draft',
                    'created_by_user_id' => Auth::guard('api')->id() ?? $request->input('created_by_user_id'),
                ]);

                foreach ($request->input('items', []) as $item) {
                    $adjustment->items()->create([
                        'item_id' => $item['item_id'],
                        'item_variant_id' => $item['item_variant_id'] ?? null,
                        'item_unit_id' => $item['item_unit_id'] ?? null,
                        'stock_batch_id' => $item['stock_batch_id'] ?? null,
                        'quantity' => $item['quantity'],
                        'unit_cost' => $item['unit_cost'] ?? 0,
                        'reason' => $item['reason'] ?? null,
                    ]);
                }

                return $adjustment;
            });

            return response()->json([
                'success' => true,
                'message' => 'Stock adjustment created successfully',
                'data' => new StockAdjustmentResource($adjustment->load('items')),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create stock adjustment', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create stock adjustment: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a single stock adjustment with its items.
     */
    public function show(string $id): StockAdjustmentResource
    {
        $adjustment = StockAdjustment::with(['items.item', 'items.itemUnit', 'items.itemVariant'])
            ->findOrFail($id);

        return new StockAdjustmentResource($adjustment);
    }

    /**
     * Update a draft adjustment's header and/or replace its items.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $adjustment = StockAdjustment::findOrFail($id);

        if ($adjustment->status !== 'draft') {
            return response()->json([
                'success' => false,
                'message' => 'Only draft adjustments can be edited.',
            ], 409);
        }

        $data = $request->validate([
            'adjustment_date' => ['nullable', 'date'],
            'adjustment_type' => ['sometimes', 'string', 'in:add,remove,write_off'],
            'reason' => ['nullable', 'string', 'in:physical_count,damaged,expired,lost,quality_issue,other'],
            'reason_description' => ['nullable', 'string'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.item_id' => ['required_with:items', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_variant_id' => ['nullable', 'integer'],
            'items.*.item_unit_id' => ['nullable', 'integer'],
            'items.*.stock_batch_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'integer', 'min:0'],
            'items.*.reason' => ['nullable', 'string'],
        ]);

        try {
            DB::connection('company')->transaction(function () use ($adjustment, $data): void {
                foreach (['adjustment_date', 'adjustment_type', 'reason', 'reason_description'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $adjustment->{$field} = $data[$field];
                    }
                }

                $adjustment->save();

                if (array_key_exists('items', $data)) {
                    $adjustment->items()->delete();

                    foreach ($data['items'] as $item) {
                        $adjustment->items()->create([
                            'item_id' => $item['item_id'],
                            'item_variant_id' => $item['item_variant_id'] ?? null,
                            'item_unit_id' => $item['item_unit_id'] ?? null,
                            'stock_batch_id' => $item['stock_batch_id'] ?? null,
                            'quantity' => $item['quantity'],
                            'unit_cost' => $item['unit_cost'] ?? 0,
                            'reason' => $item['reason'] ?? null,
                        ]);
                    }
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Stock adjustment updated successfully',
                'data' => new StockAdjustmentResource($adjustment->fresh()->load('items')),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update stock adjustment', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update stock adjustment: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Approve a draft adjustment: post a movement per item, then mark approved.
     */
    public function approve(Request $request, string $id): JsonResponse
    {
        $adjustment = StockAdjustment::with('items')->findOrFail($id);

        if ($adjustment->status !== 'draft') {
            return response()->json([
                'success' => false,
                'message' => 'Only draft adjustments can be approved.',
            ], 409);
        }

        try {
            $userId = Auth::guard('api')->id() ?? $request->input('created_by_user_id');

            DB::connection('company')->transaction(function () use ($adjustment, $request, $userId): void {
                foreach ($adjustment->items as $item) {
                    $transaction = $this->stockMovementService->postMovement([
                        'item_id' => $item->item_id,
                        'branch_id' => $request->input('branch_id'),
                        'item_variant_id' => $item->item_variant_id,
                        'item_unit_id' => $item->item_unit_id,
                        'stock_batch_id' => $item->stock_batch_id,
                        'type_code' => $adjustment->adjustment_type === 'add' ? 'adjustment_up' : 'adjustment_down',
                        'quantity' => $item->quantity,
                        'unit_cost' => $item->unit_cost,
                        'reference_type' => 'stock_adjustment',
                        'reference_id' => $adjustment->id,
                        'reference_number' => $adjustment->adjustment_number,
                        'narration' => 'Stock adjustment '.$adjustment->adjustment_number,
                        'created_by' => $userId,
                    ]);

                    $item->stock_transaction_id = $transaction->id;
                    $item->save();
                }

                $adjustment->status = 'approved';
                $adjustment->approved_by_user_id = $userId;
                $adjustment->approved_at = now();
                $adjustment->save();
            });

            return response()->json([
                'success' => true,
                'message' => 'Stock adjustment approved successfully',
                'data' => new StockAdjustmentResource($adjustment->load('items')),
            ]);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to approve stock adjustment', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve stock adjustment: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a draft adjustment (only drafts may be removed).
     */
    public function destroy(string $id): JsonResponse
    {
        $adjustment = StockAdjustment::findOrFail($id);

        if ($adjustment->status !== 'draft') {
            return response()->json([
                'success' => false,
                'message' => 'Only draft adjustments can be deleted.',
            ], 409);
        }

        try {
            $adjustment->delete();

            return response()->json([
                'success' => true,
                'message' => 'Stock adjustment deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete stock adjustment', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete stock adjustment: '.$e->getMessage(),
            ], 500);
        }
    }

    private function generateAdjustmentNumber(): string
    {
        return strtoupper(uniqid('ADJ-')).'-'.substr((string) mt_rand(1000, 9999), 0, 4);
    }
}
