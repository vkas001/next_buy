<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers\Public;

use Ibiz\Modules\Website\Http\Resources\PublicWebsiteCategoryResource;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

/**
 * Public list of active categories for one content type (plan §5.2).
 */
class PublicCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        $type = (string) $request->input('type', WebsiteCategory::TYPE_BLOG);

        if (! in_array($type, WebsiteCategory::types(), true)) {
            return response()->json([
                'error' => 'invalid_type',
                'message' => 'The type must be one of: '.implode(', ', WebsiteCategory::types()).'.',
            ], 422);
        }

        $categories = WebsiteCategory::query()
            ->active()
            ->ofType($type)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return PublicWebsiteCategoryResource::collection($categories);
    }
}
