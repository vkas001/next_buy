<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Resources\StockReservationResource;
use Ibiz\Modules\Inventory\Models\Stock\StockReservation;
use Ibiz\Modules\Inventory\Services\StockReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Stock reservation registry. Reservations are created by source documents
 * (sales orders, etc.); this exposes the registry and a release action.
 */
class StockReservationController extends Controller
{
    public function __construct(
        protected StockReservationService $reservations,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = StockReservation::query()->with(['item']);

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        if ($request->filled('reference_type')) {
            $query->where('reference_type', $request->input('reference_type'));
        }

        if ($request->filled('reference_id')) {
            $query->where('reference_id', $request->integer('reference_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return StockReservationResource::collection(
            $query->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(string $id): StockReservationResource
    {
        return new StockReservationResource(
            StockReservation::with(['item'])->findOrFail($id)
        );
    }

    /**
     * Release the reservations held for a source document.
     */
    public function release(string $id): JsonResponse
    {
        $reservation = StockReservation::query()->findOrFail($id);

        $this->reservations->release(
            (string) $reservation->reference_type,
            (int) $reservation->reference_id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Reservations released for the source document.',
        ]);
    }
}
