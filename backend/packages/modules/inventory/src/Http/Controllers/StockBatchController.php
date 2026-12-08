<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Resources\StockBatchResource;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockBatchController extends Controller
{
    /**
     * List stock batches.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = StockBatch::query()->with(['item', 'itemVariant']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('batch_number', 'like', "%{$search}%")
                    ->orWhere('supplier_batch_number', 'like', "%{$search}%")
                    ->orWhereHas('item', function ($q) use ($search): void {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->input('item_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $batches = $query->orderByDesc('id')->paginate($perPage);

        return StockBatchResource::collection($batches);
    }

    /**
     * Show a single stock batch.
     */
    public function show(string $id): StockBatchResource
    {
        $batch = StockBatch::with(['item', 'itemVariant'])->findOrFail($id);

        return new StockBatchResource($batch);
    }
}
