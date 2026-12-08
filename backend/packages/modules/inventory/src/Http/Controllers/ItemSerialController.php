<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Models\Item\ItemSerial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Serial-number registry (read-only). Serials are created/issued by stock
 * movements; this exposes the ledger of units for lookup.
 */
class ItemSerialController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ItemSerial::query();

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('serial_number', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));
        $page = $query->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ItemSerial::query()->findOrFail($id),
        ]);
    }
}
