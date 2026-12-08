<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers\Public;

use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Http\Resources\PublicWebsitePostResource;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Services\WebsiteCacheService;
use Ibiz\Modules\Website\Support\WebsiteListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

/**
 * Unauthenticated public blog API. The route group is guarded by
 * ResolvePublicWebsite, which resolved the host to a company and activated
 * that company connection, so every CompanyScoped query below reads exactly
 * the resolved company's database.
 *
 * Every query goes through `publiclyVisible()`, so drafts, scheduled, future
 * published, unpublished, archived, and soft-deleted posts are never returned.
 */
class PublicPostController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = WebsitePost::query()->with(['categories', 'tags'])->publiclyVisible();

        if ($request->filled('category')) {
            $slug = (string) $request->input('category');
            $query->whereHas('categories', function (Builder $inner) use ($slug): void {
                $inner->where('slug', $slug)
                    ->where('content_type', WebsiteCategory::TYPE_BLOG)
                    ->where('is_active', true);
            });
        }

        if ($request->filled('tag')) {
            $slug = (string) $request->input('tag');
            $query->whereHas('tags', fn (Builder $inner) => $inner->where('slug', $slug));
        }

        if (($featured = WebsiteListQuery::boolean($request, 'featured')) !== null) {
            $query->where('is_featured', $featured);
        }

        if (($search = WebsiteListQuery::search($request)) !== null) {
            $needle = '%'.WebsiteListQuery::escapeLike($search).'%';
            $query->where(function (Builder $inner) use ($needle): void {
                $inner->where('title', 'like', $needle)->orWhere('excerpt', 'like', $needle);
            });
        }

        $query
            ->orderBy(WebsiteListQuery::sortBy($request, ['published_at', 'title', 'sort_order', 'created_at'], 'published_at'), WebsiteListQuery::sortDirection($request, 'desc'))
            ->orderByDesc('id');

        return PublicWebsitePostResource::collection($query->paginate(WebsiteListQuery::perPage($request)));
    }

    public function featured(Request $request): AnonymousResourceCollection
    {
        $query = WebsitePost::query()
            ->with(['categories', 'tags'])
            ->publiclyVisible()
            ->featured()
            ->orderBy('sort_order')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        $limit = min(50, WebsiteListQuery::perPage($request, 10));

        return PublicWebsitePostResource::collection($query->limit($limit)->get());
    }

    public function show(Request $request, string $slug, WebsiteCacheService $cache): JsonResponse
    {
        $payload = $cache->rememberContent(
            (string) tenant()->id,
            (int) $request->attributes->get('website_company_id'),
            'post:'.$slug,
            ContentStatus::Published->value,
            function () use ($slug): ?array {
                $post = WebsitePost::query()
                    ->with(['categories', 'tags'])
                    ->publiclyVisible()
                    ->where('slug', $slug)
                    ->first();

                return $post === null ? null : (new PublicWebsitePostResource($post))->resolve();
            },
        );

        if ($payload === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Not found.'], 404);
        }

        return response()->json(['data' => $payload]);
    }
}
