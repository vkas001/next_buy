<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AppModule;
use App\Models\ModuleCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manage module↔category assignments (central module_categories pivot).
 *
 * Called from the Company Categories admin page to set which industry
 * categories a module is restricted to.
 */
class ModuleCategoryController extends Controller
{
    /**
     * List category assignments for an app module.
     */
    public function index(AppModule $appModule): JsonResponse
    {
        $assignments = $appModule->categoryAssignments()->get()->map(fn (ModuleCategory $mc) => [
            'category_key' => $mc->category_key,
            'default_in_category' => (bool) $mc->default_in_category,
        ]);

        return response()->json(['success' => true, 'data' => $assignments]);
    }

    /**
     * Sync category assignments for an app module. Replaces all rows.
     * Body: array of { category_key, default_in_category }.
     */
    public function sync(Request $request, AppModule $appModule): JsonResponse
    {
        $data = $request->validate([
            'categories' => ['required', 'array'],
            'categories.*.category_key' => ['required', 'string', 'max:100'],
            'categories.*.default_in_category' => ['nullable', 'boolean'],
        ]);

        $appModule->categoryAssignments()->delete();

        foreach ($data['categories'] as $item) {
            ModuleCategory::create([
                'app_module_id' => $appModule->id,
                'category_key' => $item['category_key'],
                'default_in_category' => $item['default_in_category'] ?? false,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Category assignments updated.',
        ]);
    }
}
