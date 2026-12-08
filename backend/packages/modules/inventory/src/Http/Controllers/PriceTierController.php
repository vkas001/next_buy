<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Resources\PriceTierResource;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PriceTierController extends Controller
{
    /**
     * List price tiers for the active company.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = PriceTier::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $tiers = $query->orderByDesc('priority')->orderBy('name')->paginate($perPage);

        return PriceTierResource::collection($tiers);
    }

    public function show(string $id): PriceTierResource
    {
        return new PriceTierResource(PriceTier::with('priceLists')->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $tier = PriceTier::create($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'priority' => ['nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['success' => true, 'data' => new PriceTierResource($tier)], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $tier = PriceTier::findOrFail($id);
        $tier->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:50'],
            'description' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['success' => true, 'data' => new PriceTierResource($tier->fresh())]);
    }

    public function destroy(string $id): JsonResponse
    {
        PriceTier::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }
}
