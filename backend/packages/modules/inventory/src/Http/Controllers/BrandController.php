<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Requests\StoreBrandRequest;
use Ibiz\Modules\Inventory\Http\Requests\UpdateBrandRequest;
use Ibiz\Modules\Inventory\Http\Resources\BrandResource;
use Ibiz\Modules\Inventory\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class BrandController extends Controller
{
    /**
     * List brands for the active company with optional search.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Brand::query();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $perPage = (int) $request->input('per_page', 20);

        $brands = $query->orderBy('name')->paginate($perPage);

        return BrandResource::collection($brands);
    }

    /**
     * Store a new brand.
     */
    public function store(StoreBrandRequest $request): JsonResponse
    {
        try {
            $brand = Brand::create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Brand created successfully',
                'data' => new BrandResource($brand),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create brand', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create brand: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific brand.
     */
    public function show(string $id): BrandResource
    {
        $brand = Brand::findOrFail($id);

        return new BrandResource($brand);
    }

    /**
     * Update a brand.
     */
    public function update(UpdateBrandRequest $request, string $id): JsonResponse
    {
        $brand = Brand::findOrFail($id);

        try {
            $brand->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Brand updated successfully',
                'data' => new BrandResource($brand),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update brand', ['brand_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update brand: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a brand.
     */
    public function destroy(string $id): JsonResponse
    {
        $brand = Brand::findOrFail($id);

        try {
            $brand->delete();

            return response()->json([
                'success' => true,
                'message' => 'Brand deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete brand', ['brand_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete brand: '.$e->getMessage(),
            ], 500);
        }
    }
}
