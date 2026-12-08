<?php

declare(strict_types=1);

namespace Ibiz\Modules\Parties\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Parties\PartyTypeCatalog;
use Illuminate\Http\JsonResponse;

/**
 * The party-type catalog for the active company's category — the vocabulary
 * the UI renders dynamic party screens from (labels + field config). Read-only
 * and category-scoped; the same payload is embedded in `/company/context`.
 */
class PartyTypeController extends Controller
{
    public function __invoke(PartyTypeCatalog $catalog): JsonResponse
    {
        $companyId = (int) config('tenant.company_id');
        $category = $companyId
            ? Company::query()->find($companyId)?->category
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'category' => $category,
                'party_types' => $catalog->vocabulary($category),
            ],
        ]);
    }
}
