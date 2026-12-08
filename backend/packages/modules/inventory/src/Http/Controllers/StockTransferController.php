<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Http\Resources\StockTransferResource;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockTransfer;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class StockTransferController extends Controller
{
    public function __construct(
        protected StockMovementService $stockMovementService
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = StockTransfer::query()->with(['fromBranch', 'toBranch']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('from_branch_id')) {
            $query->where('from_branch_id', $request->integer('from_branch_id'));
        }

        if ($request->filled('to_branch_id')) {
            $query->where('to_branch_id', $request->integer('to_branch_id'));
        }

        $transfers = $query->with('items')->orderByDesc('id')->paginate((int) $request->input('per_page', 20));

        return StockTransferResource::collection($transfers);
    }

    public function show(string $id): StockTransferResource
    {
        $transfer = StockTransfer::with([
            'fromBranch',
            'toBranch',
            'items.item',
            'items.itemUnit',
            'items.stockTransaction',
            'items.stockTransactionIn',
        ])->findOrFail($id);

        return new StockTransferResource($transfer);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fiscal_year_id' => ['required', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'from_branch_id' => ['required', 'integer', Rule::exists(Branch::class, 'id')],
            'to_branch_id' => ['required', 'integer', Rule::exists(Branch::class, 'id'), 'different:from_branch_id'],
            'transfer_date_en' => ['required', 'date'],
            'transfer_date_np' => ['nullable', 'string', 'max:20'],
            'narration' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            // Model-based rules so they resolve on the company connection.
            'items.*.item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'items.*.item_unit_id' => ['nullable', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'items.*.batch_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.rate' => ['nullable', 'integer', 'min:0'],
            'items.*.remarks' => ['nullable', 'string'],
        ]);

        $transfer = DB::connection('company')->transaction(function () use ($data, $request): StockTransfer {
            $transfer = StockTransfer::create([
                'fiscal_year_id' => $data['fiscal_year_id'],
                'from_branch_id' => $data['from_branch_id'],
                'to_branch_id' => $data['to_branch_id'],
                'transfer_no' => $this->generateTransferNumber(),
                'transfer_date_en' => $data['transfer_date_en'],
                'transfer_date_np' => $data['transfer_date_np'] ?? null,
                'status' => 'draft',
                'narration' => $data['narration'] ?? null,
                'created_by' => Auth::guard('api')->id() ?? $request->input('created_by'),
            ]);

            foreach ($data['items'] as $index => $item) {
                $quantity = (float) $item['quantity'];
                $rate = (int) ($item['rate'] ?? 0);

                $transfer->items()->create([
                    'line_no' => $index + 1,
                    'item_id' => $item['item_id'],
                    'item_unit_id' => $item['item_unit_id'] ?? null,
                    'batch_id' => $item['batch_id'] ?? null,
                    'quantity' => $quantity,
                    'rate' => $rate,
                    'amount' => (int) round($quantity * $rate),
                    'remarks' => $item['remarks'] ?? null,
                ]);
            }

            return $transfer;
        });

        return response()->json([
            'success' => true,
            'message' => 'Stock transfer created successfully',
            'data' => new StockTransferResource($transfer->load(['fromBranch', 'toBranch', 'items.item', 'items.itemUnit'])),
        ], 201);
    }

    /**
     * Post a draft transfer: move stock OUT of the source branch and IN to the
     * destination branch through the single stock conduit (R3), then lock it.
     */
    public function post(Request $request, string $id): JsonResponse
    {
        $transfer = StockTransfer::findOrFail($id);

        if ($transfer->status === 'posted') {
            return $this->transferResponse($transfer, 'Stock transfer already posted');
        }

        if ($transfer->status === 'cancelled') {
            return response()->json([
                'success' => false,
                'message' => 'A cancelled stock transfer cannot be posted.',
            ], 409);
        }

        try {
            DB::connection('company')->transaction(function () use ($transfer, $request): void {
                $locked = StockTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->status === 'posted') {
                    return;
                }

                $userId = Auth::guard('api')->id() ?? $request->input('created_by');
                $date = $locked->transfer_date_en?->format('Y-m-d') ?? now()->toDateString();

                foreach ($locked->items()->get() as $item) {
                    $quantity = (float) $item->quantity;

                    if ($quantity <= 0) {
                        continue;
                    }

                    $out = $this->stockMovementService->postMovement([
                        'item_id' => $item->item_id,
                        'item_unit_id' => $item->item_unit_id,
                        'stock_batch_id' => $item->batch_id,
                        'branch_id' => $locked->from_branch_id,
                        'fiscal_year_id' => $locked->fiscal_year_id,
                        'type_code' => 'transfer_out',
                        'quantity' => $quantity,
                        'unit_cost' => (int) $item->rate,
                        'reference_type' => 'stock_transfer',
                        'reference_id' => $locked->getKey(),
                        'reference_number' => $locked->transfer_no,
                        'narration' => 'Stock transfer '.$locked->transfer_no.' (out)',
                        'transaction_date' => $date,
                        'idempotency_key' => 'stock_transfer:'.$locked->getKey().':'.$item->getKey().':out',
                        'created_by' => $userId,
                    ]);

                    $in = $this->stockMovementService->postMovement([
                        'item_id' => $item->item_id,
                        'item_unit_id' => $item->item_unit_id,
                        'stock_batch_id' => $item->batch_id,
                        'branch_id' => $locked->to_branch_id,
                        'fiscal_year_id' => $locked->fiscal_year_id,
                        'type_code' => 'transfer_in',
                        'quantity' => $quantity,
                        'unit_cost' => (int) $item->rate,
                        'reference_type' => 'stock_transfer',
                        'reference_id' => $locked->getKey(),
                        'reference_number' => $locked->transfer_no,
                        'narration' => 'Stock transfer '.$locked->transfer_no.' (in)',
                        'transaction_date' => $date,
                        'idempotency_key' => 'stock_transfer:'.$locked->getKey().':'.$item->getKey().':in',
                        'created_by' => $userId,
                    ]);

                    $item->stock_transaction_id = $out->id;
                    $item->stock_transaction_in_id = $in->id;
                    $item->save();
                }

                $locked->status = 'posted';
                $locked->posted_at = now();
                $locked->approved_by = $userId;
                $locked->save();
            });

            return $this->transferResponse($transfer->fresh(), 'Stock transfer posted successfully');
        } catch (InsufficientStockException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to post stock transfer', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to post stock transfer: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Cancel a transfer. A draft is discarded with no stock effect; a posted
     * transfer is reversed (stock back at the source, out of the destination).
     */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $transfer = StockTransfer::findOrFail($id);

        if ($transfer->status === 'cancelled') {
            return $this->transferResponse($transfer, 'Stock transfer already cancelled');
        }

        try {
            DB::connection('company')->transaction(function () use ($transfer, $request): void {
                $locked = StockTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->status === 'cancelled') {
                    return;
                }

                if ($locked->status === 'posted') {
                    $userId = Auth::guard('api')->id() ?? $request->input('created_by');
                    $date = now()->toDateString();

                    foreach ($locked->items()->get() as $item) {
                        $quantity = (float) $item->quantity;

                        if ($quantity <= 0) {
                            continue;
                        }

                        // Undo transfer_out: stock back IN at the source branch.
                        $this->stockMovementService->postMovement([
                            'item_id' => $item->item_id,
                            'item_unit_id' => $item->item_unit_id,
                            'stock_batch_id' => $item->batch_id,
                            'branch_id' => $locked->from_branch_id,
                            'fiscal_year_id' => $locked->fiscal_year_id,
                            'type_code' => 'reverse_transfer_out',
                            'quantity' => $quantity,
                            'unit_cost' => (int) $item->rate,
                            'reference_type' => 'stock_transfer_reversal',
                            'reference_id' => $locked->getKey(),
                            'reference_number' => $locked->transfer_no,
                            'narration' => 'Reversal of stock transfer '.$locked->transfer_no.' (out)',
                            'transaction_date' => $date,
                            'idempotency_key' => 'stock_transfer:'.$locked->getKey().':'.$item->getKey().':out:reverse',
                            'created_by' => $userId,
                        ]);

                        // Undo transfer_in: stock OUT of the destination branch.
                        $this->stockMovementService->postMovement([
                            'item_id' => $item->item_id,
                            'item_unit_id' => $item->item_unit_id,
                            'stock_batch_id' => $item->batch_id,
                            'branch_id' => $locked->to_branch_id,
                            'fiscal_year_id' => $locked->fiscal_year_id,
                            'type_code' => 'reverse_transfer_in',
                            'quantity' => $quantity,
                            'unit_cost' => (int) $item->rate,
                            'reference_type' => 'stock_transfer_reversal',
                            'reference_id' => $locked->getKey(),
                            'reference_number' => $locked->transfer_no,
                            'narration' => 'Reversal of stock transfer '.$locked->transfer_no.' (in)',
                            'transaction_date' => $date,
                            'idempotency_key' => 'stock_transfer:'.$locked->getKey().':'.$item->getKey().':in:reverse',
                            'created_by' => $userId,
                        ]);
                    }
                }

                $locked->status = 'cancelled';
                $locked->cancelled_at = now();
                $locked->cancellation_reason = $request->input('cancellation_reason');
                $locked->save();
            });

            return $this->transferResponse($transfer->fresh(), 'Stock transfer cancelled successfully');
        } catch (InsufficientStockException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to cancel stock transfer', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel stock transfer: '.$e->getMessage(),
            ], 500);
        }
    }

    private function transferResponse(StockTransfer $transfer, string $message): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new StockTransferResource($transfer->load([
                'fromBranch', 'toBranch', 'items.item', 'items.itemUnit',
            ])),
        ]);
    }

    private function generateTransferNumber(): string
    {
        return strtoupper(uniqid('TRF-')).'-'.random_int(1000, 9999);
    }
}
