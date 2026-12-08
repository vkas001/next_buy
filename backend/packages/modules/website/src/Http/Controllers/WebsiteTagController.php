<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Requests\StoreWebsiteTagRequest;
use Ibiz\Modules\Website\Http\Requests\UpdateWebsiteTagRequest;
use Ibiz\Modules\Website\Http\Resources\WebsiteTagResource;
use Ibiz\Modules\Website\Models\WebsiteTag;
use Ibiz\Modules\Website\Services\WebsiteSlugService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier shared tags (plan §5.1). Tags are not soft-deleted, so the
 * base restore action is unused.
 */
class WebsiteTagController extends AbstractWebsiteContentController
{
    protected string $model = WebsiteTag::class;

    protected string $resource = WebsiteTagResource::class;

    protected string $label = 'Tag';

    /** @var list<string> */
    protected array $searchable = ['name'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'slug', 'created_at', 'updated_at'];

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    protected bool $supportsStatusFilter = false;

    public function __construct(protected WebsiteSlugService $slugs) {}

    public function store(StoreWebsiteTagRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['slug'] = $this->resolveSlug($data);

        $row = WebsiteTag::create($data);
        $this->invalidateCache();

        return (new WebsiteTagResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateWebsiteTagRequest $request, string $id): JsonResource
    {
        $row = WebsiteTag::findOrFail($id);
        $data = $request->validated();

        if (array_key_exists('slug', $data) && is_string($data['slug']) && $data['slug'] !== '') {
            $data['slug'] = $this->slugs->normalize($data['slug']);
        } else {
            unset($data['slug']);
        }

        $row->update($data);
        $this->invalidateCache();

        return new WebsiteTagResource($row->refresh());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveSlug(array $data): string
    {
        if (isset($data['slug']) && is_string($data['slug']) && $data['slug'] !== '') {
            return $this->slugs->normalize($data['slug']);
        }

        return $this->slugs->unique(WebsiteTag::class, (string) $data['name']);
    }
}
