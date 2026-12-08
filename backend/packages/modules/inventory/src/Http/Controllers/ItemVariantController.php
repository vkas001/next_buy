<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Inventory\Http\Resources\ItemVariantResource;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ItemVariantController extends ModuleCrudController
{
    protected string $model = ItemVariant::class;

    protected string $resource = ItemVariantResource::class;

    protected string $label = 'Item variant';

    /** @var array<int, string> */
    protected array $searchable = ['sku', 'variant_name', 'barcode'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'id'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'tax_category_id' => ['nullable', 'integer', Rule::exists(TaxCategory::class, 'id')],
            'sku' => ['required', 'string', 'max:100', Rule::unique(ItemVariant::class, 'sku')->ignore($id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique(ItemVariant::class, 'barcode')->ignore($id)],
            'mpn' => 'nullable|string|max:100',
            'variant_name' => 'nullable|string|max:255',
            'attr_value_1' => 'nullable|string|max:255',
            'attr_value_2' => 'nullable|string|max:255',
            'attr_value_3' => 'nullable|string|max:255',
            'variant_attributes' => 'nullable|array',
            'purchase_price' => 'nullable|integer|min:0',
            'sale_price' => 'nullable|integer|min:0',
            'mrp' => 'nullable|integer|min:0',
            'min_sale_price' => 'nullable|integer|min:0',
            'weight' => 'nullable|numeric|min:0',
            'length' => 'nullable|numeric|min:0',
            'width' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
            'track_inventory' => 'boolean',
            'minimum_stock' => 'nullable|numeric|min:0',
            'reorder_level' => 'nullable|integer|min:0',
            'reorder_quantity' => 'nullable|integer|min:0',
            'stock_status' => 'nullable|in:in_stock,out_of_stock,pre_order,backorder,discontinued',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('item_id')) {
            $query->where('item_id', (int) $request->input('item_id'));
        }
    }
}
