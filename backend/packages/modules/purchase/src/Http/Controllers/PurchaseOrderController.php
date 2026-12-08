<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\StorePurchaseOrderRequest;
use Ibiz\Modules\Purchase\Http\Requests\UpdatePurchaseOrderRequest;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseOrderItemResource;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseOrderResource;
use Ibiz\Modules\Purchase\Models\PurchaseOrder;
use Ibiz\Modules\Purchase\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    public function __construct(protected PurchaseOrderService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PurchaseOrder::query()->with(['items', 'supplier', 'purchaseType', 'branch']);

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('po_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        foreach (['status', 'branch_id', 'supplier_account_id', 'purchase_type_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return PurchaseOrderResource::collection(
            $query->orderByDesc('order_date')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(string $id): PurchaseOrderResource
    {
        $order = PurchaseOrder::with(['items', 'supplier', 'purchaseType', 'branch'])->findOrFail($id);

        return new PurchaseOrderResource($order);
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);

        $order = $this->service->create($data, $items, (int) $request->user()->id);

        return (new PurchaseOrderResource($order))->response()->setStatusCode(201);
    }

    public function update(UpdatePurchaseOrderRequest $request, string $id): PurchaseOrderResource
    {
        $order = PurchaseOrder::findOrFail($id);

        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);

        return new PurchaseOrderResource($this->service->update($order, $data, $items));
    }

    public function destroy(string $id): Response
    {
        $order = PurchaseOrder::findOrFail($id);

        if ($order->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ['Only draft purchase orders can be deleted.'],
            ]);
        }

        $order->delete();

        return response()->noContent();
    }

    public function submit(string $id): PurchaseOrderResource
    {
        return new PurchaseOrderResource($this->service->submit(PurchaseOrder::findOrFail($id)));
    }

    /**
     * Approve a purchase order (single-level approval workflow).
     */
    public function approve(Request $request, string $id): PurchaseOrderResource
    {
        $data = $request->validate(['approval_notes' => ['nullable', 'string']]);

        return new PurchaseOrderResource(
            $this->service->approve(PurchaseOrder::findOrFail($id), $data['approval_notes'] ?? null)
        );
    }

    /**
     * Reject a purchase order at the approval step.
     */
    public function reject(Request $request, string $id): PurchaseOrderResource
    {
        $data = $request->validate(['approval_notes' => ['nullable', 'string']]);

        return new PurchaseOrderResource(
            $this->service->reject(PurchaseOrder::findOrFail($id), $data['approval_notes'] ?? null)
        );
    }

    public function cancel(string $id): PurchaseOrderResource
    {
        return new PurchaseOrderResource($this->service->cancel(PurchaseOrder::findOrFail($id)));
    }

    public function receivableLines(string $id): AnonymousResourceCollection
    {
        $order = PurchaseOrder::findOrFail($id);
        $lines = $this->service->receivableLines($order)->load('item', 'itemUnit');

        return PurchaseOrderItemResource::collection($lines);
    }

    public function returnableLines(string $id): AnonymousResourceCollection
    {
        $order = PurchaseOrder::findOrFail($id);
        $lines = $this->service->returnableLines($order)->load('item', 'itemUnit');

        return PurchaseOrderItemResource::collection($lines);
    }
}
