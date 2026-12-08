<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Resources\PriceListResource;
use Ibiz\Modules\Inventory\Models\Item\PriceList;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PriceListController extends Controller
{
    /**
     * List price lists for the active company, optionally filtered by tier.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = PriceList::query()->with(['priceTier']);

        if ($request->filled('price_tier_id')) {
            $query->where('price_tier_id', $request->integer('price_tier_id'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->boolean('is_default')) {
            $query->where('is_default', true);
        }

        $lists = $query->orderBy('name')->paginate($perPage);

        return PriceListResource::collection($lists);
    }

    public function show(string $id): PriceListResource
    {
        return new PriceListResource(PriceList::with('priceTier')->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $list = PriceList::create($request->validate([
            'price_tier_id' => ['required', 'integer', Rule::exists(PriceTier::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string'],
        ]));

        return response()->json(['success' => true, 'data' => new PriceListResource($list->load('priceTier'))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $list = PriceList::findOrFail($id);
        $list->update($request->validate([
            'price_tier_id' => ['sometimes', 'required', 'integer', Rule::exists(PriceTier::class, 'id')],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:50'],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:valid_from'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]));

        return response()->json(['success' => true, 'data' => new PriceListResource($list->fresh('priceTier'))]);
    }

    public function destroy(string $id): JsonResponse
    {
        PriceList::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }
}
