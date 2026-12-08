<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Manufacturing\Http\Requests\StoreMfgBomRequest;
use Ibiz\Modules\Manufacturing\Http\Requests\UpdateMfgBomRequest;
use Ibiz\Modules\Manufacturing\Http\Resources\MfgBomResource;
use Ibiz\Modules\Manufacturing\Models\MfgBom;
use Ibiz\Modules\Manufacturing\Services\ManufacturingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-tier bill-of-materials CRUD (with nested component lines).
 */
class MfgBomController extends Controller
{
    public function __construct(private readonly ManufacturingService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = MfgBom::query()->with('lines');

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('product_item_id')) {
            $query->where('product_item_id', (int) $request->input('product_item_id'));
        }

        $query->orderBy('name');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => MfgBomResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $bom = MfgBom::query()->with('lines')->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new MfgBomResource($bom))->resolve()]);
    }

    public function store(StoreMfgBomRequest $request): JsonResponse
    {
        $bom = $this->service->createBom($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Bill of materials created successfully',
            'data' => (new MfgBomResource($bom))->resolve(),
        ], 201);
    }

    public function update(UpdateMfgBomRequest $request, string $id): JsonResponse
    {
        $bom = MfgBom::query()->findOrFail($id);

        $bom = $this->service->updateBom($bom, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Bill of materials updated successfully',
            'data' => (new MfgBomResource($bom))->resolve(),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $bom = MfgBom::query()->findOrFail($id);

        if ($bom->productionOrders()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'A bill of materials with production orders cannot be deleted.',
            ], 422);
        }

        $bom->delete();

        return response()->json([
            'success' => true,
            'message' => 'Bill of materials deleted successfully',
        ]);
    }
}
