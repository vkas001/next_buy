<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Sales\Http\Requests\CancelSalesPaymentRequest;
use Ibiz\Modules\Sales\Http\Requests\StoreSalesPaymentRequest;
use Ibiz\Modules\Sales\Http\Requests\UpdateSalesPaymentRequest;
use Ibiz\Modules\Sales\Http\Resources\SalesPaymentResource;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Ibiz\Modules\Sales\Services\SalesPaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Sales payment (receipt / collection) API surface: pending CRUD + post / cancel.
 *
 * Validation lives in Form Requests, the lifecycle in SalesPaymentService, and
 * serialization in SalesPaymentResource.
 */
class SalesPaymentController extends Controller
{
    public function __construct(
        protected SalesPaymentService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = SalesPayment::query()->with($this->relations());

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function (Builder $q) use ($search): void {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->input('payment_status'));
        }

        if ($request->filled('payment_type')) {
            $query->where('payment_type', $request->input('payment_type'));
        }

        if ($request->filled('sales_document_id')) {
            $query->where('sales_document_id', $request->integer('sales_document_id'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return SalesPaymentResource::collection(
            $query->orderByDesc('payment_date')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(string $id): SalesPaymentResource
    {
        return new SalesPaymentResource(
            SalesPayment::with($this->relations())->findOrFail($id)
        );
    }

    public function store(StoreSalesPaymentRequest $request): JsonResponse
    {
        $payment = $this->service->create(
            $request->validated(),
            (int) $request->user()->id,
        );

        return (new SalesPaymentResource($payment))->response()->setStatusCode(201);
    }

    public function update(UpdateSalesPaymentRequest $request, string $id): SalesPaymentResource
    {
        $payment = SalesPayment::findOrFail($id);

        return new SalesPaymentResource(
            $this->service->update($payment, $request->validated())
        );
    }

    public function destroy(string $id): Response
    {
        $this->service->destroy(SalesPayment::findOrFail($id));

        return response()->noContent();
    }

    public function post(string $id): SalesPaymentResource
    {
        $payment = SalesPayment::findOrFail($id);

        return new SalesPaymentResource($this->service->post($payment));
    }

    public function cancel(CancelSalesPaymentRequest $request, string $id): SalesPaymentResource
    {
        $payment = SalesPayment::findOrFail($id);

        return new SalesPaymentResource(
            $this->service->cancel($payment, $request->validated('cancellation_reason'))
        );
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return ['paymentMethod', 'document'];
    }
}
