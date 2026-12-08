<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Requests\StoreWebsiteCategoryRequest;
use Ibiz\Modules\Website\Http\Requests\UpdateWebsiteCategoryRequest;
use Ibiz\Modules\Website\Http\Resources\WebsiteCategoryResource;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Ibiz\Modules\Website\Services\WebsiteSlugService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier blog/project categories (plan §5.1).
 */
class WebsiteCategoryController extends AbstractWebsiteContentController
{
    protected string $model = WebsiteCategory::class;

    protected string $resource = WebsiteCategoryResource::class;

    protected string $label = 'Category';

    /** @var list<string> */
    protected array $searchable = ['name', 'description'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'slug', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'sort_order';

    protected string $defaultDirection = 'asc';

    protected bool $supportsStatusFilter = false;

    public function __construct(protected WebsiteSlugService $slugs) {}

    public function store(StoreWebsiteCategoryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['slug'] = $this->resolveSlug($data);

        $row = WebsiteCategory::create($data);
        $this->invalidateCache();

        return (new WebsiteCategoryResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateWebsiteCategoryRequest $request, string $id): JsonResource
    {
        $row = WebsiteCategory::findOrFail($id);
        $data = $request->validated();

        if (array_key_exists('slug', $data) && is_string($data['slug']) && $data['slug'] !== '') {
            $data['slug'] = $this->slugs->normalize($data['slug']);
        } else {
            unset($data['slug']);
        }

        $row->update($data);
        $this->invalidateCache();

        return new WebsiteCategoryResource($row->refresh());
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('content_type')) {
            $contentType = (string) $request->input('content_type');

            if (in_array($contentType, WebsiteCategory::types(), true)) {
                $query->where('content_type', $contentType);
            }
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
    }

    protected function guardRestore(Model $row): void
    {
        /** @var WebsiteCategory $row */
        $this->slugs->assertAvailableForRestore(
            WebsiteCategory::class,
            (string) $row->slug,
            (int) $row->id,
            ['content_type' => $row->content_type],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveSlug(array $data): string
    {
        // An explicit slug is client-owned: honour it exactly (normalized) and
        // let the FormRequest's unique rule reject a collision (422). Only a
        // name-derived slug is auto-suffixed to guarantee uniqueness.
        if (isset($data['slug']) && is_string($data['slug']) && $data['slug'] !== '') {
            return $this->slugs->normalize($data['slug']);
        }

        return $this->slugs->unique(
            WebsiteCategory::class,
            (string) $data['name'],
            null,
            ['content_type' => $data['content_type'] ?? null],
        );
    }
}
