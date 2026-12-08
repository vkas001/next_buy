<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Http\Requests\StoreOpeningStockRequest;
use Ibiz\Modules\Inventory\Http\Resources\OpeningStockResource;
use Ibiz\Modules\Inventory\Models\OpeningStock;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OpeningStockController extends Controller
{
    public function __construct(
        protected StockMovementService $stockMovementService
    ) {}

    /**
     * List opening stock entries.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = OpeningStock::query()->with(['item', 'itemUnit', 'fiscalYear']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->whereHas('item', function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->input('item_id'));
        }

        $entries = $query->orderByDesc('id')->paginate($perPage);

        return OpeningStockResource::collection($entries);
    }

    /**
     * Store a new opening stock entry.
     */
    public function store(StoreOpeningStockRequest $request): JsonResponse
    {
        $fiscalYearId = $request->input('fiscal_year_id')
            ?: config('tenant.fiscal_year_id')
            ?: $this->activeFiscalYearId();

        if (! $fiscalYearId) {
            return response()->json([
                'success' => false,
                'message' => 'No active fiscal year is available for opening stock.',
            ], 422);
        }

        try {
            $entry = DB::connection('company')->transaction(function () use ($request, $fiscalYearId): OpeningStock {
                $userId = Auth::guard('api')->id() ?? $request->input('recorded_by');
                $branchId = $request->input('branch_id', config('tenant.branch_id'));

                $entry = OpeningStock::create([
                    'branch_id' => $branchId,
                    'item_id' => $request->input('item_id'),
                    'item_variant_id' => $request->input('item_variant_id'),
                    'batch_number' => $request->input('batch_number'),
                    'expiry_date' => $request->input('expiry_date'),
                    'manufacturing_date' => $request->input('manufacturing_date'),
                    'quantity' => $request->input('quantity'),
                    'unit_cost' => $request->input('unit_cost', 0),
                    'item_unit_id' => $request->input('item_unit_id'),
                    'fiscal_year_id' => $fiscalYearId,
                    'is_locked' => true,
                    'locked_at' => now(),
                    'locked_by' => $userId,
                    'recorded_at' => $request->input('recorded_at', now()),
                    'recorded_by' => $userId,
                    'notes' => $request->input('notes'),
                ]);

                // Opening balance flows through the single stock conduit (R3) so
                // stock_master/stock_transactions stay authoritative.
                $this->stockMovementService->postMovement([
                    'item_id' => $entry->item_id,
                    'item_variant_id' => $entry->item_variant_id,
                    'item_unit_id' => $entry->item_unit_id,
                    'branch_id' => $branchId,
                    'fiscal_year_id' => $fiscalYearId,
                    'type_code' => 'opening',
                    'quantity' => (float) $entry->quantity,
                    'unit_cost' => (int) $entry->unit_cost,
                    'batch_number' => $entry->batch_number,
                    'manufacturing_date' => $entry->manufacturing_date?->toDateString(),
                    'expiry_date' => $entry->expiry_date?->toDateString(),
                    'received_date' => $entry->recorded_at?->toDateString(),
                    'reference_type' => 'opening_stock',
                    'reference_id' => $entry->id,
                    'reference_number' => 'OS-'.str_pad((string) $entry->id, 6, '0', STR_PAD_LEFT),
                    'narration' => 'Opening stock',
                    'transaction_date' => $entry->recorded_at ?? now(),
                    'idempotency_key' => 'opening_stock:'.$entry->id,
                    'created_by' => $userId,
                ]);

                return $entry;
            });

            return response()->json([
                'success' => true,
                'message' => 'Opening stock recorded successfully',
                'data' => new OpeningStockResource($entry->load(['item', 'itemUnit', 'fiscalYear'])),
            ], 201);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to create opening stock', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create opening stock: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a single opening stock entry.
     */
    public function show(string $id): OpeningStockResource
    {
        $entry = OpeningStock::with(['item', 'itemUnit', 'fiscalYear'])
            ->findOrFail($id);

        return new OpeningStockResource($entry);
    }

    /**
     * Update an opening stock entry.
     */
    public function update(StoreOpeningStockRequest $request, string $id): JsonResponse
    {
        $entry = OpeningStock::findOrFail($id);

        if ($entry->is_locked) {
            return response()->json([
                'success' => false,
                'message' => 'Posted opening stock is locked; correct it with a stock adjustment instead.',
            ], 409);
        }

        try {
            $entry->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Opening stock updated successfully',
                'data' => new OpeningStockResource($entry->fresh()->load(['item', 'itemUnit', 'fiscalYear'])),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update opening stock', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update opening stock.',
            ], 500);
        }
    }

    /**
     * Delete an opening stock entry.
     */
    public function destroy(string $id): JsonResponse
    {
        $entry = OpeningStock::findOrFail($id);

        if ($entry->is_locked) {
            return response()->json([
                'success' => false,
                'message' => 'Posted opening stock is locked and cannot be deleted.',
            ], 409);
        }

        try {
            $entry->delete();

            return response()->json([
                'success' => true,
                'message' => 'Opening stock entry deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete opening stock', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete opening stock: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * First active fiscal year in the active company database.
     */
    private function activeFiscalYearId(): ?int
    {
        return FiscalYear::query()->where('is_active', true)->orderByDesc('id')->value('id');
    }
}
