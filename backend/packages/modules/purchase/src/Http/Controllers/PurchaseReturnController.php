<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\StorePurchaseReturnRequest;
use Ibiz\Modules\Purchase\Http\Requests\UpdatePurchaseReturnRequest;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseReturnResource;
use Ibiz\Modules\Purchase\Models\PurchaseReturn;
use Ibiz\Modules\Purchase\Services\PurchaseReturnService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

/**
 * Purchase return / debit note API surface (draft CRUD + post / cancel).
 *
 * Validation lives in Form Requests, the lifecycle in PurchaseReturnService,
 * and serialization in PurchaseReturnResource.
 */
class PurchaseReturnController extends Controller
{
    public function __construct(
        protected PurchaseReturnService $purchaseReturnService
    ) {}

    /**
     * List purchase returns with optional filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PurchaseReturn::query()->with($this->relations());

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('purchase_bill_id')) {
            $query->where('purchase_bill_id', $request->integer('purchase_bill_id'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_id'));
        } elseif ($request->filled('supplier_account_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_account_id'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('return_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('return_date', '<=', $request->input('to_date'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function (Builder $q) use ($search): void {
                $q->where('return_number', 'like', "%{$search}%")
                    ->orWhere('reference_no', 'like', "%{$search}%")
                    ->orWhere('supplier_note_number', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return PurchaseReturnResource::collection(
            $query->orderByDesc('return_date')->orderByDesc('id')->paginate($perPage)
        );
    }

    /**
     * Show a single return with its lines.
     */
    public function show(string $id): PurchaseReturnResource
    {
        return new PurchaseReturnResource(
            PurchaseReturn::with($this->relations())->findOrFail($id)
        );
    }

    /**
     * Create a draft purchase return (debit note).
     */
    public function store(StorePurchaseReturnRequest $request): JsonResponse
    {
        $return = $this->purchaseReturnService->create(
            $request->validated(),
            (int) (Auth::guard('api')->id() ?? Auth::id())
        );

        return $this->respond(new PurchaseReturnResource($return), 201, 'Purchase return created successfully');
    }

    /**
     * Update a draft purchase return.
     */
    public function update(UpdatePurchaseReturnRequest $request, string $id): JsonResponse
    {
        $return = PurchaseReturn::findOrFail($id);

        $return = $this->purchaseReturnService->update($return, $request->validated());

        return $this->respond(new PurchaseReturnResource($return), 200, 'Purchase return updated successfully');
    }

    /**
     * Discard a draft purchase return.
     */
    public function destroy(string $id): JsonResponse
    {
        $return = PurchaseReturn::findOrFail($id);

        $this->purchaseReturnService->destroy($return);

        return response()->json([
            'success' => true,
            'message' => 'Purchase return deleted successfully',
        ]);
    }

    /**
     * Post a draft return (idempotent; reversal voucher + stock out).
     */
    public function post(string $id): JsonResponse
    {
        $return = PurchaseReturn::findOrFail($id);

        $return = $this->purchaseReturnService->post($return);

        return $this->respond(new PurchaseReturnResource($return), 200, 'Purchase return posted successfully');
    }

    /**
     * Cancel a draft return (discard only — never cancels the source GRN).
     */
    public function cancel(string $id): JsonResponse
    {
        $return = PurchaseReturn::findOrFail($id);

        $return = $this->purchaseReturnService->cancel($return);

        return $this->respond(new PurchaseReturnResource($return), 200, 'Purchase return cancelled successfully');
    }

    /**
     * Reverse a POSTED return (mirror voucher + stock back in; idempotent).
     */
    public function reverse(Request $request, string $id): JsonResponse
    {
        $return = PurchaseReturn::findOrFail($id);
        $reason = $request->input('reason');

        $return = $this->purchaseReturnService->reverse(
            $return,
            is_string($reason) && $reason !== '' ? $reason : null,
        );

        return $this->respond(new PurchaseReturnResource($return), 200, 'Purchase return reversed successfully');
    }

    private function respond(PurchaseReturnResource $resource, int $status, string $message): JsonResponse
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
        return ['items.item', 'items.itemUnit', 'purchaseBill', 'supplier', 'voucher'];
    }
}
