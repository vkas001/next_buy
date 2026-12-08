<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Services\WebsiteCacheService;
use Ibiz\Modules\Website\Support\WebsiteListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Shared CRUD + rewrite pipeline for company-tier website content.
 *
 * Concrete controllers declare the model, resource, search/sort allowlists and
 * any entity-specific index filters, then implement `store`/`update` with
 * their typed FormRequest (typed route-model injection keeps the subclasses
 * clean while this base owns the identical list/show/delete/publish/unpublish/
 * restore behaviour).
 *
 * Every mutation invalidates the tenant+company website cache so a publish,
 * unpublish, restore or delete can never leave a stale public payload behind.
 */
abstract class AbstractWebsiteContentController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    /** @var class-string<JsonResource> */
    protected string $resource;

    protected string $label = 'Content';

    /** @var list<string> */
    protected array $searchable = ['title'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'slug', 'status', 'published_at', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    protected bool $supportsStatusFilter = true;

    /** @var list<string> */
    protected array $with = [];

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ($this->model)::query();

        if ($this->with !== []) {
            $query->with($this->with);
        }

        $this->applyIndexFilters($request, $query);

        if ($request->boolean('with_trashed') && $this->usesSoftDeletes()) {
            $query->withTrashed();
        }

        if ($this->supportsStatusFilter && $request->filled('status')) {
            $status = (string) $request->input('status');

            if (in_array($status, ContentStatus::values(), true)) {
                $query->where('status', $status);
            }
        }

        if (($search = WebsiteListQuery::search($request)) !== null) {
            $needle = '%'.WebsiteListQuery::escapeLike($search).'%';

            $query->where(function (Builder $inner) use ($needle): void {
                foreach ($this->searchable as $column) {
                    $inner->orWhere($column, 'like', $needle);
                }
            });
        }

        $query
            ->orderBy(WebsiteListQuery::sortBy($request, $this->sortable, $this->defaultSort), WebsiteListQuery::sortDirection($request, $this->defaultDirection))
            ->orderBy('id', 'desc');

        return ($this->resource)::collection($query->paginate(WebsiteListQuery::perPage($request)));
    }

    public function show(string $id): JsonResource
    {
        return new ($this->resource)($this->newQuery()->findOrFail($id));
    }

    public function destroy(string $id): Response
    {
        $row = $this->newQuery()->findOrFail($id);
        $row->delete();

        $this->invalidateCache();

        return response()->noContent();
    }

    public function publish(string $id): JsonResource
    {
        $row = $this->newQuery()->findOrFail($id);
        $row->publish();

        $this->invalidateCache();

        return new ($this->resource)($this->loadRow($row));
    }

    public function unpublish(string $id): JsonResource
    {
        $row = $this->newQuery()->findOrFail($id);
        $row->unpublish();

        $this->invalidateCache();

        return new ($this->resource)($this->loadRow($row));
    }

    public function restore(string $id): JsonResource
    {
        $model = $this->model;
        $row = $model::withTrashed()->findOrFail($id);

        $this->guardRestore($row);
        $row->restore();

        $this->invalidateCache();

        return new ($this->resource)($this->loadRow($row));
    }

    protected function newQuery(): Builder
    {
        $query = ($this->model)::query();

        return $this->with === [] ? $query : $query->with($this->with);
    }

    protected function loadRow(Model $row): Model
    {
        $row->refresh();

        return $this->with === [] ? $row : $row->load($this->with);
    }

    /**
     * Entity-specific management index filters (e.g. category_id, content_type).
     *
     * @param  Builder<Model>  $query
     */
    protected function applyIndexFilters(Request $request, Builder $query): void {}

    /**
     * Hook for entities whose slug must be re-checked before a soft-delete
     * restore (defensive — the slug service reserves trashed slugs).
     */
    protected function guardRestore(Model $row): void {}

    protected function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->model), true);
    }

    protected function invalidateCache(): void
    {
        app(WebsiteCacheService::class)->forget((string) tenant()->id, (int) config('tenant.company_id'));
    }
}
