<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\StoreGoodReceiptNoteRequest;
use Ibiz\Modules\Purchase\Http\Requests\UpdateGoodReceiptNoteRequest;
use Ibiz\Modules\Purchase\Http\Resources\GoodReceiptNoteResource;
use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Ibiz\Modules\Purchase\Services\GoodReceiptService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

/**
 * Good Receipt Note API surface (draft CRUD + confirm / cancel).
 *
 * Thin by design: validation lives in Form Requests, the lifecycle in
 * GoodReceiptService, and serialization in GoodReceiptNoteResource.
 */
class GoodReceiptNoteController extends Controller
{
    public function __construct(
        protected GoodReceiptService $goodReceiptService
    ) {}

    /**
     * List GRNs with optional filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = GoodReceiptNote::query()->with($this->relations());

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('purchase_order_id')) {
            $query->where('purchase_order_id', $request->integer('purchase_order_id'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_id'));
        } elseif ($request->filled('supplier_account_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_account_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function (Builder $q) use ($search): void {
                $q->where('grn_number', 'like', "%{$search}%")
                    ->orWhere('supplier_invoice_number', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return GoodReceiptNoteResource::collection($query->orderByDesc('id')->paginate($perPage));
    }

    /**
     * Show a single GRN with its lines.
     */
    public function show(string $id): GoodReceiptNoteResource
    {
        return new GoodReceiptNoteResource(
            GoodReceiptNote::with($this->relations())->findOrFail($id)
        );
    }

    /**
     * Create a draft GRN.
     */
    public function store(StoreGoodReceiptNoteRequest $request): JsonResponse
    {
        $grn = $this->goodReceiptService->create(
            $request->validated(),
            (int) (Auth::guard('api')->id() ?? Auth::id())
        );

        $grn->load($this->relations());

        return $this->respond(new GoodReceiptNoteResource($grn), 201, 'Good receipt note created successfully');
    }

    /**
     * Update a draft GRN.
     */
    public function update(UpdateGoodReceiptNoteRequest $request, string $id): JsonResponse
    {
        $grn = GoodReceiptNote::findOrFail($id);

        $grn = $this->goodReceiptService->update($grn, $request->validated());

        return $this->respond(new GoodReceiptNoteResource($grn->load($this->relations())), 200, 'Good receipt note updated successfully');
    }

    /**
     * Delete a draft GRN (confirmed GRNs must be cancelled, not deleted).
     */
    public function destroy(string $id): JsonResponse
    {
        $grn = GoodReceiptNote::findOrFail($id);

        if ($grn->status !== 'draft') {
            return response()->json([
                'success' => false,
                'message' => 'Only draft good receipt notes can be deleted.',
            ], 409);
        }

        $grn->delete();

        return response()->json([
            'success' => true,
            'message' => 'Good receipt note deleted successfully',
        ]);
    }

    /**
     * Confirm a draft GRN (stock-only; idempotent).
     */
    public function confirm(string $id): JsonResponse
    {
        $grn = GoodReceiptNote::findOrFail($id);

        $grn = $this->goodReceiptService->confirm($grn);

        return $this->respond(new GoodReceiptNoteResource($grn->load($this->relations())), 200, 'Good receipt note confirmed successfully');
    }

    /**
     * Cancel a GRN (reverses stock when it was confirmed).
     */
    public function cancel(string $id): JsonResponse
    {
        $grn = GoodReceiptNote::findOrFail($id);

        $grn = $this->goodReceiptService->cancel($grn);

        return $this->respond(new GoodReceiptNoteResource($grn->load($this->relations())), 200, 'Good receipt note cancelled successfully');
    }

    /**
     * @param  mixed  $payload
     */
    private function respond(GoodReceiptNoteResource $resource, int $status, string $message): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $resource->resolve(),
        ], $status);
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return ['purchaseOrder', 'items.item', 'items.itemUnit', 'items.stockBatch', 'landedCosts'];
    }
}
