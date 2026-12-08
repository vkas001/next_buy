<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Requests\StoreWebsitePostRequest;
use Ibiz\Modules\Website\Http\Requests\UpdateWebsitePostRequest;
use Ibiz\Modules\Website\Http\Resources\WebsitePostResource;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Services\WebsiteContentSanitizer;
use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Ibiz\Modules\Website\Services\WebsiteSlugService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier blog posts (plan §5.1) with publish/unpublish/restore.
 *
 * Rich bodies are sanitized on write (and again on public serialization),
 * slugs are normalized/uniquified per company, and SEO is normalized before
 * persistence. `created_by`/`updated_by` are set from the authenticated user
 * and are never mass-assignable.
 */
class WebsitePostController extends AbstractWebsiteContentController
{
    protected string $model = WebsitePost::class;

    protected string $resource = WebsitePostResource::class;

    protected string $label = 'Post';

    /** @var list<string> */
    protected array $searchable = ['title', 'excerpt', 'slug'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'slug', 'status', 'published_at', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    /** @var list<string> */
    protected array $with = ['categories', 'tags'];

    public function __construct(
        protected WebsiteSlugService $slugs,
        protected WebsiteSeoNormalizer $seo,
        protected WebsiteContentSanitizer $sanitizer,
    ) {}

    public function store(StoreWebsitePostRequest $request): JsonResponse
    {
        $data = $request->validated();
        $categoryIds = $this->pullRelationIds($data, 'category_ids');
        $tagIds = $this->pullRelationIds($data, 'tag_ids');

        $data = $this->prepareContent($data);

        if (empty($data['slug'])) {
            $data['slug'] = $this->slugs->unique(WebsitePost::class, (string) $data['title']);
        }

        $row = new WebsitePost;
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

        return (new WebsitePostResource($this->loadRow($row)))->response()->setStatusCode(201);
    }

    public function update(UpdateWebsitePostRequest $request, string $id): JsonResource
    {
        $row = WebsitePost::findOrFail($id);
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

        return new WebsitePostResource($this->loadRow($row));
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
        /** @var WebsitePost $row */
        $this->slugs->assertAvailableForRestore(WebsitePost::class, (string) $row->slug, (int) $row->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareContent(array $data): array
    {
        if (array_key_exists('body', $data)) {
            $data['body'] = $this->sanitizer->sanitize($data['body'] === null ? null : (string) $data['body']);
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
