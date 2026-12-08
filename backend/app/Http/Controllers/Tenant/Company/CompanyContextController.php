<?php

namespace App\Http\Controllers\Tenant\Company;

use App\Http\Controllers\Controller;
use App\Models\AppModule;
use App\Models\Company;
use App\Services\Parties\PartyTypeCatalog;
use App\Services\Vocabulary\VocabularyResolver;
use Illuminate\Http\Request;

/**
 * Returns the active company context: the resolved company, its industry
 * category vocabulary, and the manifest modules filtered by category.
 */
class CompanyContextController extends Controller
{
    public function __invoke(Request $request)
    {
        $companyId = (int) config('tenant.company_id');

        if (! $companyId) {
            return response()->json(['error' => 'No active company context.'], 422);
        }

        $company = Company::query()->find($companyId);

        if (! $company) {
            return response()->json(['error' => 'Company not found.'], 404);
        }

        // Merged vocabulary: canonical defaults overlaid by the category's
        // stored overrides, so the shell always has a complete label map (D5).
        $vocabulary = app(VocabularyResolver::class)->forCategory($company->category);

        // Fetch active modules, filtered by category.
        // A module is visible when either:
        //   - It has NO module_categories row (universal), OR
        //   - It has a module_categories row matching the company's category
        $modules = AppModule::query()
            ->active()
            ->windows()
            ->ordered()
            ->whereJsonContains('realms', 'company')
            ->get()
            ->load('categoryAssignments')
            ->filter(function (AppModule $module) use ($company): bool {
                $restricted = $module->restrictedCategoryKeys();

                if ($restricted === null) {
                    return true; // universal — no restriction
                }

                if (! $company->category) {
                    return false; // restricted but company has no category
                }

                return in_array($company->category, $restricted, true);
            })
            ->values();

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'category' => $company->category,
            ],
            'modules' => $modules->map(fn (AppModule $m) => [
                'key' => $m->key,
                'module_key' => $m->module_key,
                'display_name' => $m->display_name,
                'component_name' => $m->component_name,
                'icon' => $m->icon,
                'permission' => $m->permission,
                'sort_order' => $m->sort_order,
            ]),
            'vocabulary' => $vocabulary,
            'party_types' => app(PartyTypeCatalog::class)->vocabulary($company->category),
            'defaults' => [
                'party_type' => $vocabulary['party:customer'] ?? null,
                'document_type' => $vocabulary['document:invoice'] ?? null,
            ],
        ]);
    }
}
