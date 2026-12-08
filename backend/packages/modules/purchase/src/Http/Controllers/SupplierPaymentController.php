<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\StoreSupplierPaymentRequest;
use Ibiz\Modules\Purchase\Http\Requests\UpdateSupplierPaymentRequest;
use Ibiz\Modules\Purchase\Http\Resources\SupplierPaymentResource;
use Ibiz\Modules\Purchase\Models\SupplierPayment;
use Ibiz\Modules\Purchase\Services\SupplierPaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

/**
 * Supplier payment API surface (draft CRUD + post / cancel).
 *
 * Validation lives in Form Requests, the lifecycle in
 * SupplierPaymentService, and serialization in SupplierPaymentResource.
 */
class SupplierPaymentController extends Controller
{
    public function __construct(
        protected SupplierPaymentService $supplierPaymentService
    ) {}

    /**
     * List supplier payments with optional filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = SupplierPayment::query()->with($this->relations());

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_id'));
        } elseif ($request->filled('supplier_account_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_account_id'));
        }

        if ($request->filled('payment_method_id')) {
            $query->where('payment_method_id', $request->integer('payment_method_id'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('payment_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('payment_date', '<=', $request->input('to_date'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function (Builder $q) use ($search): void {
                $q->where('payment_no', 'like', "%{$search}%")
                    ->orWhere('reference_no', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return SupplierPaymentResource::collection(
            $query->orderByDesc('payment_date')->orderByDesc('id')->paginate($perPage)
        );
    }

    /**
     * Show a single payment with its allocations.
     */
    public function show(string $id): SupplierPaymentResource
    {
        return new SupplierPaymentResource(
            SupplierPayment::with($this->relations())->findOrFail($id)
        );
    }

    /**
     * Create a draft payment (allocations optional).
     */
    public function store(StoreSupplierPaymentRequest $request): JsonResponse
    {
        $payment = $this->supplierPaymentService->create(
            $request->validated(),
            (int) (Auth::guard('api')->id() ?? Auth::id())
        );

        return $this->respond(new SupplierPaymentResource($payment), 201, 'Supplier payment created successfully');
    }

    /**
     * Update a draft payment.
     */
    public function update(UpdateSupplierPaymentRequest $request, string $id): JsonResponse
    {
        $payment = SupplierPayment::findOrFail($id);

        $payment = $this->supplierPaymentService->update($payment, $request->validated());

        return $this->respond(new SupplierPaymentResource($payment), 200, 'Supplier payment updated successfully');
    }

    /**
     * Delete a draft payment.
     */
    public function destroy(string $id): JsonResponse
    {
        $payment = SupplierPayment::findOrFail($id);

        $this->supplierPaymentService->destroy($payment);

        return response()->json([
            'success' => true,
            'message' => 'Supplier payment deleted successfully',
        ]);
    }

    /**
     * Post a draft payment (idempotent; allocates to bills, posts the voucher).
     */
    public function post(string $id): JsonResponse
    {
        $payment = SupplierPayment::findOrFail($id);

        $payment = $this->supplierPaymentService->post($payment);

        return $this->respond(new SupplierPaymentResource($payment), 200, 'Supplier payment posted successfully');
    }

    /**
     * Cancel a draft payment.
     */
    public function cancel(string $id): JsonResponse
    {
        $payment = SupplierPayment::findOrFail($id);

        $payment = $this->supplierPaymentService->cancel($payment);

        return $this->respond(new SupplierPaymentResource($payment), 200, 'Supplier payment cancelled successfully');
    }

    private function respond(SupplierPaymentResource $resource, int $status, string $message): JsonResponse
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
        return ['allocations.purchaseBill', 'supplier', 'cashBankAccount', 'paymentMethod'];
    }
}
