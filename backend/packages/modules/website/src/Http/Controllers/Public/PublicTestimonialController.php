<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers\Public;

use Ibiz\Modules\Website\Http\Resources\PublicWebsiteTestimonialResource;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Ibiz\Modules\Website\Support\WebsiteListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

/**
 * Unauthenticated public testimonials API. Only published testimonials are
 * returned, and the public resource never exposes moderation/internal fields.
 */
class PublicTestimonialController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = WebsiteTestimonial::query()->with('project')->publiclyVisible();

        if (($featured = WebsiteListQuery::boolean($request, 'featured')) !== null) {
            $query->where('is_featured', $featured);
        }

        $query
            ->orderBy(WebsiteListQuery::sortBy($request, ['published_at', 'sort_order', 'rating', 'created_at'], 'sort_order'), WebsiteListQuery::sortDirection($request, 'asc'))
            ->orderByDesc('id');

        return PublicWebsiteTestimonialResource::collection($query->paginate(WebsiteListQuery::perPage($request)));
    }

    public function featured(Request $request): AnonymousResourceCollection
    {
        $query = WebsiteTestimonial::query()
            ->with('project')
            ->publiclyVisible()
            ->featured()
            ->orderBy('sort_order')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        $limit = min(50, WebsiteListQuery::perPage($request, 10));

        return PublicWebsiteTestimonialResource::collection($query->limit($limit)->get());
    }
}
