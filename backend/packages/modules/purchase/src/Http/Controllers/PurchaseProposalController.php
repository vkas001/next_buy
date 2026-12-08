<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\ConvertPurchaseProposalRequest;
use Ibiz\Modules\Purchase\Http\Requests\GeneratePurchaseProposalRequest;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseProposalResource;
use Ibiz\Modules\Purchase\Models\PurchaseProposal;
use Ibiz\Modules\Purchase\Services\ReorderProposalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

/**
 * Auto-reorder proposals: list open suggestions, regenerate them from stock
 * levels, convert one into a draft PO, or dismiss it.
 */
class PurchaseProposalController extends Controller
{
    public function __construct(
        protected ReorderProposalService $service
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PurchaseProposal::query()->with(['item', 'branch', 'purchaseOrder']);

        $query->where('status', $request->input('status', 'open'));

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return PurchaseProposalResource::collection($query->orderByDesc('id')->paginate($perPage));
    }

    public function show(string $id): PurchaseProposalResource
    {
        return new PurchaseProposalResource(
            PurchaseProposal::with(['item', 'branch', 'purchaseOrder'])->findOrFail($id)
        );
    }

    /**
     * Regenerate the open proposals from current stock levels.
     */
    public function generate(GeneratePurchaseProposalRequest $request): AnonymousResourceCollection
    {
        $branchId = $request->validated('branch_id');

        $proposals = $this->service->generate($branchId === null ? null : (int) $branchId);

        return PurchaseProposalResource::collection($proposals);
    }

    public function convert(ConvertPurchaseProposalRequest $request, string $id): JsonResponse
    {
        $proposal = $this->service->convert(
            PurchaseProposal::findOrFail($id),
            $request->validated(),
            (int) (Auth::guard('api')->id() ?? Auth::id())
        );

        return response()->json([
            'success' => true,
            'message' => 'Purchase proposal converted to a draft purchase order.',
            'data' => (new PurchaseProposalResource($proposal))->resolve(),
        ]);
    }

    public function dismiss(string $id): PurchaseProposalResource
    {
        return new PurchaseProposalResource(
            $this->service->dismiss(PurchaseProposal::findOrFail($id))
        );
    }
}
