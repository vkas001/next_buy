<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Sales\Http\Requests\CancelSalesDocumentRequest;
use Ibiz\Modules\Sales\Http\Requests\StoreSalesDocumentRequest;
use Ibiz\Modules\Sales\Http\Requests\StoreSalesReturnRequest;
use Ibiz\Modules\Sales\Http\Requests\UpdateSalesDocumentRequest;
use Ibiz\Modules\Sales\Http\Resources\SalesDocumentResource;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Sales\Services\SalesDocumentService;
use Ibiz\Modules\Sales\Services\SalesPostingService;
use Ibiz\Modules\Sales\Services\SalesReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SalesDocumentController extends Controller
{
    public function __construct(
        protected SalesDocumentService $service,
        protected SalesPostingService $posting,
        protected SalesReturnService $returns,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = SalesDocument::query()->with(['items', 'customer', 'salesDocumentType', 'branch']);

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('document_status')) {
            $query->where('document_status', $request->input('document_status'));
        }

        if ($request->filled('sales_document_type_id')) {
            $query->where('sales_document_type_id', $request->input('sales_document_type_id'));
        }

        if ($request->filled('customer_id')) {
            $query->where('company_customer_id', $request->input('customer_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        if ($request->filled('parent_document_id')) {
            $query->where('parent_document_id', $request->input('parent_document_id'));
        }

        if ($request->boolean('is_return')) {
            $query->whereNotNull('parent_document_id');
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return SalesDocumentResource::collection(
            $query->orderByDesc('document_date')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(string $id): SalesDocumentResource
    {
        $document = SalesDocument::with(['items', 'customer', 'salesDocumentType', 'branch'])->findOrFail($id);

        return new SalesDocumentResource($document);
    }

    public function store(StoreSalesDocumentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);

        $document = $this->service->create($data, $items, (int) $request->user()->id);

        return (new SalesDocumentResource($document))->response()->setStatusCode(201);
    }

    public function update(UpdateSalesDocumentRequest $request, string $id): SalesDocumentResource
    {
        $document = SalesDocument::findOrFail($id);

        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);

        return new SalesDocumentResource($this->service->update($document, $data, $items));
    }

    public function destroy(string $id): Response
    {
        $this->service->delete(SalesDocument::findOrFail($id));

        return response()->noContent();
    }

    public function nextNumber(string $id): JsonResponse
    {
        $document = SalesDocument::findOrFail($id);

        return response()->json([
            'data' => [
                'document_number' => $this->service->previewNumber($document),
            ],
        ]);
    }

    /**
     * Post a draft document: stock OUT + balanced voucher in one transaction.
     */
    public function post(string $id): SalesDocumentResource
    {
        $document = SalesDocument::findOrFail($id);

        return new SalesDocumentResource($this->posting->post($document));
    }

    /**
     * Cancel a posted document: reversal voucher + stock restore.
     */
    public function cancel(CancelSalesDocumentRequest $request, string $id): SalesDocumentResource
    {
        $document = SalesDocument::findOrFail($id);

        return new SalesDocumentResource(
            $this->posting->cancel($document, $request->validated('cancellation_reason')),
        );
    }

    /**
     * Convert a document into a new draft of a target type
     * (quote → order → challan → invoice).
     */
    public function convert(Request $request, string $id): SalesDocumentResource
    {
        $validated = $request->validate([
            'sales_document_type_id' => ['required', 'integer', Rule::exists(SalesDocumentType::class, 'id')],
        ]);

        $document = SalesDocument::findOrFail($id);

        return new SalesDocumentResource(
            $this->service->convert(
                $document,
                (int) $validated['sales_document_type_id'],
                (int) $request->user()->id,
            )
        );
    }

    /**
     * Remaining returnable quantity per posted line.
     */
    public function returnableLines(string $id): JsonResponse
    {
        $document = SalesDocument::findOrFail($id);

        return response()->json([
            'data' => $this->returns->returnableLines($document),
        ]);
    }

    /**
     * Create and post a credit note for the requested lines.
     */
    public function returnDocument(StoreSalesReturnRequest $request, string $id): JsonResponse
    {
        $document = SalesDocument::findOrFail($id);

        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);

        $creditNote = $this->returns->createReturn($document, $items, $data, (int) $request->user()->id);

        return (new SalesDocumentResource($creditNote))->response()->setStatusCode(201);
    }
}
