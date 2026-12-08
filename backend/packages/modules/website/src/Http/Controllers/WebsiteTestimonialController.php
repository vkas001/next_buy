<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Requests\StoreWebsiteTestimonialRequest;
use Ibiz\Modules\Website\Http\Requests\UpdateWebsiteTestimonialRequest;
use Ibiz\Modules\Website\Http\Resources\WebsiteTestimonialResource;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier testimonials (plan §5.1) with publish/unpublish/restore.
 */
class WebsiteTestimonialController extends AbstractWebsiteContentController
{
    protected string $model = WebsiteTestimonial::class;

    protected string $resource = WebsiteTestimonialResource::class;

    protected string $label = 'Testimonial';

    /** @var list<string> */
    protected array $searchable = ['name', 'organization', 'quote'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'status', 'published_at', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'sort_order';

    protected string $defaultDirection = 'asc';

    public function store(StoreWebsiteTestimonialRequest $request): JsonResponse
    {
        $data = $request->validated();

        $row = new WebsiteTestimonial;
        $row->fill($data);
        $row->created_by = $request->user()?->id;
        $row->updated_by = $request->user()?->id;
        $row->save();

        $this->invalidateCache();

        return (new WebsiteTestimonialResource($row->refresh()))->response()->setStatusCode(201);
    }

    public function update(UpdateWebsiteTestimonialRequest $request, string $id): JsonResource
    {
        $row = WebsiteTestimonial::findOrFail($id);

        $row->fill($request->validated());
        $row->updated_by = $request->user()?->id;
        $row->save();

        $this->invalidateCache();

        return new WebsiteTestimonialResource($row->refresh());
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('project_id')) {
            $query->where('project_id', (int) $request->input('project_id'));
        }

        if ($request->has('is_featured')) {
            $query->where('is_featured', $request->boolean('is_featured'));
        }
    }
}
