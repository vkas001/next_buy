<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Sales\Http\Requests\CancelSalesHoldRequest;
use Ibiz\Modules\Sales\Http\Requests\ConvertSalesHoldRequest;
use Ibiz\Modules\Sales\Http\Requests\StoreSalesHoldRequest;
use Ibiz\Modules\Sales\Http\Resources\SalesDocumentResource;
use Ibiz\Modules\Sales\Http\Resources\SalesHoldResource;
use Ibiz\Modules\Sales\Models\SalesDocumentHold;
use Ibiz\Modules\Sales\Services\SalesHoldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Held / suspended / layaway carts (retail plan P1): park, resume, convert to
 * a sale, or cancel with a deposit refund.
 */
class SalesHoldController extends Controller
{
    public function __construct(
        protected SalesHoldService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = SalesDocumentHold::query()->with('customer', 'salesDocument');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('customer_id')) {
            $query->where('company_customer_id', $request->integer('customer_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('hold_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return SalesHoldResource::collection($query->orderByDesc('id')->paginate($perPage));
    }

    public function show(string $id): SalesHoldResource
    {
        return new SalesHoldResource(
            SalesDocumentHold::with('customer', 'salesDocument')->findOrFail($id)
        );
    }

    public function store(StoreSalesHoldRequest $request): JsonResponse
    {
        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);

        $hold = $this->service->create($data, $items, (int) $request->user()->id);

        return (new SalesHoldResource($hold))->response()->setStatusCode(201);
    }

    public function resume(string $id): SalesHoldResource
    {
        return new SalesHoldResource($this->service->resume(SalesDocumentHold::findOrFail($id)));
    }

    /**
     * Convert a held cart into a draft sales document from its snapshot.
     */
    public function convert(ConvertSalesHoldRequest $request, string $id): JsonResponse
    {
        $hold = SalesDocumentHold::findOrFail($id);

        $document = $this->service->convert(
            $hold,
            (int) $request->validated('sales_document_type_id'),
            (int) $request->user()->id,
        );

        $hold->refresh()->load('customer', 'salesDocument');

        return response()->json([
            'data' => [
                'hold' => (new SalesHoldResource($hold))->resolve(),
                'document' => (new SalesDocumentResource($document))->resolve(),
            ],
        ], 201);
    }

    public function cancel(CancelSalesHoldRequest $request, string $id): SalesHoldResource
    {
        return new SalesHoldResource(
            $this->service->cancel(
                SalesDocumentHold::findOrFail($id),
                $request->validated('cancellation_reason'),
            )
        );
    }
}
