<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Cafe\Http\Resources\CafeRecipeResource;
use Ibiz\Modules\Cafe\Models\CafeMenuItem;
use Ibiz\Modules\Cafe\Models\CafeRecipe;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cafe recipes (ingredient bills of materials): one recipe per menu item with
 * its ingredient lines. Company-tier, so all writes run on the company
 * connection.
 */
class CafeRecipeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CafeRecipe::query()->with(['lines', 'menuItem']);

        if ($request->filled('menu_item_id')) {
            $query->where('menu_item_id', (int) $request->input('menu_item_id'));
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => CafeRecipeResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $recipe = CafeRecipe::query()->with(['lines', 'menuItem'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new CafeRecipeResource($recipe))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $recipe = DB::connection('company')->transaction(function () use ($validated): CafeRecipe {
            $recipe = CafeRecipe::query()->create([
                'menu_item_id' => (int) $validated['menu_item_id'],
                'name' => $validated['name'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->replaceLines($recipe, $validated['lines']);

            return $recipe->load('lines');
        });

        return response()->json([
            'success' => true,
            'message' => 'Recipe created successfully',
            'data' => (new CafeRecipeResource($recipe))->resolve(),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $recipe = CafeRecipe::query()->findOrFail($id);
        $validated = $this->validatePayload($request, (int) $id);

        $recipe = DB::connection('company')->transaction(function () use ($recipe, $validated): CafeRecipe {
            $recipe->update([
                'menu_item_id' => (int) $validated['menu_item_id'],
                'name' => $validated['name'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->replaceLines($recipe, $validated['lines']);

            return $recipe->load('lines');
        });

        return response()->json([
            'success' => true,
            'message' => 'Recipe updated successfully',
            'data' => (new CafeRecipeResource($recipe))->resolve(),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        CafeRecipe::query()->findOrFail($id)->delete();

        return response()->json(['success' => true, 'message' => 'Recipe deleted successfully']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'menu_item_id' => [
                'required', 'integer',
                Rule::exists(CafeMenuItem::class, 'id'),
                Rule::unique(CafeRecipe::class, 'menu_item_id')->ignore($id),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.ingredient_item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'lines.*.unit_id' => ['nullable', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function replaceLines(CafeRecipe $recipe, array $lines): void
    {
        $recipe->lines()->delete();

        foreach ($lines as $line) {
            $recipe->lines()->create([
                'ingredient_item_id' => (int) $line['ingredient_item_id'],
                'unit_id' => isset($line['unit_id']) && $line['unit_id'] !== null ? (int) $line['unit_id'] : null,
                'quantity' => (string) $line['quantity'],
            ]);
        }
    }
}
