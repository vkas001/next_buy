<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\StorePurchaseBillRequest;
use Ibiz\Modules\Purchase\Http\Requests\UpdatePurchaseBillRequest;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseBillPostingResource;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseBillPreviewResource;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseBillResource;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Services\PurchaseBillPostingService;
use Ibiz\Modules\Purchase\Services\PurchaseBillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Purchase Bill API (draft CRUD + preview → lock → post, cancel, returns).
 *
 * Thin controller: validation lives in Form Requests, the lifecycle and
 * server-authoritative totals live in PurchaseBillService, and every response
 * is a Resource.
 */
class PurchaseBillController extends Controller
{
    public function __construct(
        protected PurchaseBillService $service,
        protected PurchaseBillPostingService $posting,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PurchaseBill::query()->with($this->relations());

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('supplier_account_id')) {
            $query->where('supplier_account_id', $request->integer('supplier_account_id'));
        }

        if ($request->filled('fiscal_year_id')) {
            $query->where('fiscal_year_id', $request->integer('fiscal_year_id'));
        }

        if ($request->filled('from')) {
            $query->whereDate('bill_date', '>=', $request->date('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('bill_date', '<=', $request->date('to'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->string('search');
            $query->where(function ($scope) use ($search): void {
                $scope->where('bill_no', 'like', '%'.$search.'%')
                    ->orWhere('supplier_bill_no', 'like', '%'.$search.'%')
                    ->orWhere('notes', 'like', '%'.$search.'%');
            });
        }

        $perPage = min(200, max(1, (int) $request->integer('per_page', 20)));

        return PurchaseBillResource::collection(
            $query->orderByDesc('bill_date')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(string $id): PurchaseBillResource
    {
        return new PurchaseBillResource(
            PurchaseBill::query()->with($this->relations())->findOrFail($id)
        );
    }

    public function store(StorePurchaseBillRequest $request): JsonResponse
    {
        $bill = $this->service->store($request->validated());

        return (new PurchaseBillResource($bill))->response()->setStatusCode(201);
    }

    public function update(UpdatePurchaseBillRequest $request, string $id): PurchaseBillResource
    {
        $bill = PurchaseBill::query()->findOrFail($id);

        return new PurchaseBillResource($this->service->update($bill, $request->validated()));
    }

    public function destroy(string $id): Response
    {
        $bill = PurchaseBill::query()->findOrFail($id);
        $this->service->destroy($bill);

        return response()->noContent();
    }

    public function preview(string $id): PurchaseBillPreviewResource
    {
        $bill = PurchaseBill::query()->findOrFail($id);

        return new PurchaseBillPreviewResource($this->posting->preview($bill));
    }

    public function post(string $id): PurchaseBillPostingResource
    {
        $bill = PurchaseBill::query()->findOrFail($id);

        return new PurchaseBillPostingResource($this->posting->post($bill));
    }

    public function cancel(string $id): PurchaseBillResource
    {
        $bill = PurchaseBill::query()->findOrFail($id);

        return new PurchaseBillResource($this->service->cancel($bill));
    }

    public function returnableLines(string $id): JsonResponse
    {
        $bill = PurchaseBill::query()->findOrFail($id);

        return response()->json(['data' => $this->service->returnableLines($bill)]);
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'items.item',
            'items.itemVariant',
            'items.itemUnit',
            'purchaseType',
            'billSundries.billSundryType',
        ];
    }
}
