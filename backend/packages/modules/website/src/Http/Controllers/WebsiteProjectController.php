<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Requests\StoreWebsiteProjectRequest;
use Ibiz\Modules\Website\Http\Requests\UpdateWebsiteProjectRequest;
use Ibiz\Modules\Website\Http\Resources\WebsiteProjectResource;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Services\WebsiteContentSanitizer;
use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Ibiz\Modules\Website\Services\WebsiteSlugService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier portfolio projects (plan §5.1) with publish/unpublish/restore.
 */
class WebsiteProjectController extends AbstractWebsiteContentController
{
    protected string $model = WebsiteProject::class;

    protected string $resource = WebsiteProjectResource::class;

    protected string $label = 'Project';

    /** @var list<string> */
    protected array $searchable = ['title', 'summary', 'client_name', 'slug'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'slug', 'status', 'published_at', 'completed_on', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    /** @var list<string> */
    protected array $with = ['categories', 'tags'];

    public function __construct(
        protected WebsiteSlugService $slugs,
        protected WebsiteSeoNormalizer $seo,
        protected WebsiteContentSanitizer $sanitizer,
    ) {}

    public function store(StoreWebsiteProjectRequest $request): JsonResponse
    {
        $data = $request->validated();
        $categoryIds = $this->pullRelationIds($data, 'category_ids');
        $tagIds = $this->pullRelationIds($data, 'tag_ids');

        $data = $this->prepareContent($data);

        if (empty($data['slug'])) {
            $data['slug'] = $this->slugs->unique(WebsiteProject::class, (string) $data['title']);
        }

        $row = new WebsiteProject;
        $row->fill($data);
        $row->created_by = $request->user()?->id;
        $row->updated_by = $request->user()?->id;
        $row->save();

        if ($categoryIds !== null) {
            $row->categories()->sync($categoryIds);
        }

        if ($tagIds !== null) {
            $row->tags()->sync($tagIds);
        }

        $this->invalidateCache();

        return (new WebsiteProjectResource($this->loadRow($row)))->response()->setStatusCode(201);
    }

    public function update(UpdateWebsiteProjectRequest $request, string $id): JsonResource
    {
        $row = WebsiteProject::findOrFail($id);
        $data = $request->validated();
        $categoryIds = $this->pullRelationIds($data, 'category_ids');
        $tagIds = $this->pullRelationIds($data, 'tag_ids');

        $data = $this->prepareContent($data);

        $row->fill($data);
        $row->updated_by = $request->user()?->id;
        $row->save();

        if ($categoryIds !== null) {
            $row->categories()->sync($categoryIds);
        }

        if ($tagIds !== null) {
            $row->tags()->sync($tagIds);
        }

        $this->invalidateCache();

        return new WebsiteProjectResource($this->loadRow($row));
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('category_id')) {
            $categoryId = (int) $request->input('category_id');
            $query->whereHas('categories', fn (Builder $inner) => $inner->whereKey($categoryId));
        }

        if ($request->filled('tag_id')) {
            $tagId = (int) $request->input('tag_id');
            $query->whereHas('tags', fn (Builder $inner) => $inner->whereKey($tagId));
        }

        if ($request->has('is_featured')) {
            $query->where('is_featured', $request->boolean('is_featured'));
        }
    }

    protected function guardRestore(Model $row): void
    {
        /** @var WebsiteProject $row */
        $this->slugs->assertAvailableForRestore(WebsiteProject::class, (string) $row->slug, (int) $row->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareContent(array $data): array
    {
        if (array_key_exists('description', $data)) {
            $data['description'] = $this->sanitizer->sanitize($data['description'] === null ? null : (string) $data['description']);
        }

        if (array_key_exists('seo', $data)) {
            $data['seo'] = $data['seo'] === null ? null : $this->seo->normalize($data['seo']);
        }

        if (isset($data['slug']) && is_string($data['slug']) && $data['slug'] !== '') {
            $data['slug'] = $this->slugs->normalize($data['slug']);
        } else {
            unset($data['slug']);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>|null
     */
    protected function pullRelationIds(array &$data, string $key): ?array
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }

        $ids = array_map(static fn (mixed $id): int => (int) $id, (array) $data[$key]);
        unset($data[$key]);

        return array_values(array_unique($ids));
    }
}
