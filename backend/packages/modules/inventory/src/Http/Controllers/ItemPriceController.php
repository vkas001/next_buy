<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Http\Resources\ItemPriceResource;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemPrice;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Item\PriceList;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ItemPriceController extends Controller
{
    /**
     * List item prices for the active company with optional filters.
     *
     * Pass `valid_now=true` to restrict to price definitions that are active
     * (is_active) during the current date window (valid_from <= today and
     * valid_to null or >= today). Rows are ordered by priority so clients can
     * pick the first entry as the best applicable price.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 20);

        $query = ItemPrice::query()
            ->with(['item', 'priceTier', 'priceList', 'taxCategory']);

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('item_variant_id')) {
            $query->where('item_variant_id', $request->integer('item_variant_id'));
        }

        if ($request->filled('item_unit_id')) {
            $query->where('item_unit_id', $request->integer('item_unit_id'));
        }

        if ($request->filled('price_tier_id')) {
            $query->where('price_tier_id', $request->integer('price_tier_id'));
        }

        if ($request->filled('price_list_id')) {
            $query->where('price_list_id', $request->integer('price_list_id'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->boolean('valid_now')) {
            $query->where('is_active', true)
                ->where(function ($q): void {
                    $q->whereNull('valid_from')
                        ->orWhere('valid_from', '<=', now()->toDateString());
                })
                ->where(function ($q): void {
                    $q->whereNull('valid_to')
                        ->orWhere('valid_to', '>=', now()->toDateString());
                });
        }

        $prices = $query->orderByDesc('priority')
            ->orderByDesc('valid_from')
            ->orderBy('id')
            ->paginate($perPage);

        return ItemPriceResource::collection($prices);
    }

    public function show(string $id): ItemPriceResource
    {
        return new ItemPriceResource(ItemPrice::with(['item', 'priceTier', 'priceList', 'taxCategory'])->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $data['created_by_user_id'] = Auth::guard('api')->id() ?? $request->input('created_by_user_id');

        $price = ItemPrice::create($data);

        return response()->json(['success' => true, 'data' => new ItemPriceResource($price->load(['item', 'priceTier', 'priceList', 'taxCategory']))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $price = ItemPrice::findOrFail($id);
        $data = $request->validate($this->rules(true));
        $data['updated_by_user_id'] = Auth::guard('api')->id() ?? $request->input('updated_by_user_id');
        $price->update($data);

        return response()->json(['success' => true, 'data' => new ItemPriceResource($price->fresh()->load(['item', 'priceTier', 'priceList', 'taxCategory']))]);
    }

    public function destroy(string $id): JsonResponse
    {
        ItemPrice::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(bool $sometimes = false): array
    {
        $required = $sometimes ? 'sometimes' : 'required';

        return [
            // Model-based rules so they resolve on the company connection.
            'item_id' => [$required, 'integer', Rule::exists(Item::class, 'id')],
            'item_variant_id' => ['nullable', 'integer', Rule::exists(ItemVariant::class, 'id')],
            'item_unit_id' => ['nullable', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'price_tier_id' => [$required, 'integer', Rule::exists(PriceTier::class, 'id')],
            'price_list_id' => ['nullable', 'integer', Rule::exists(PriceList::class, 'id')],
            'purchase_price' => ['sometimes', 'integer', 'min:0'],
            'sale_price' => ['sometimes', 'integer', 'min:0'],
            'mrp' => ['sometimes', 'integer', 'min:0'],
            'min_sale_price' => ['sometimes', 'integer', 'min:0'],
            'max_discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'max_discount_amount' => ['sometimes', 'integer', 'min:0'],
            'min_quantity' => ['sometimes', 'numeric', 'gt:0'],
            'max_quantity' => ['nullable', 'numeric', 'gt:min_quantity'],
            'is_tax_inclusive' => ['sometimes', 'boolean'],
            'tax_category_id' => ['nullable', 'integer'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'priority' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
