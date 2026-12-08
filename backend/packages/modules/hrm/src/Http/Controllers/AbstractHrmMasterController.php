<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Support\HrmListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Shared list/show/delete/restore pipeline for company-tier HRM masters.
 *
 * Concrete controllers declare the model, resource, search/sort allowlists and
 * any entity-specific index filters, then implement `store`/`update` with
 * their typed FormRequest. List responses use the platform envelope
 * (`{ data, links, meta }` via the paginated resource collection).
 */
abstract class AbstractHrmMasterController extends Controller
{
    /** Columns carrying a DB unique index that a soft delete must release. */
    private const CODE_COLUMNS = ['code', 'employee_code'];

    private const CODE_TOMBSTONE = '#deleted-';

    /** @var class-string<Model> */
    protected string $model;

    /** @var class-string<JsonResource> */
    protected string $resource;

    /** Optional separate resource for list responses (e.g. to omit detail-only PII). */
    protected ?string $listResource = null;

    protected string $label = 'Record';

    /** @var list<string> */
    protected array $searchable = ['code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'code', 'created_at', 'updated_at'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'asc';

    protected bool $supportsActiveFilter = true;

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

        if ($this->supportsActiveFilter && $request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if (($search = HrmListQuery::search($request)) !== null) {
            $needle = '%'.HrmListQuery::escapeLike($search).'%';

            $query->where(function (Builder $inner) use ($needle): void {
                foreach ($this->searchable as $column) {
                    $inner->orWhere($column, 'like', $needle);
                }
            });
        }

        $query
            ->orderBy(HrmListQuery::sortBy($request, $this->sortable, $this->defaultSort), HrmListQuery::sortDirection($request, $this->defaultDirection))
            ->orderBy('id', 'asc');

        return ($this->listResource ?? $this->resource)::collection($query->paginate(HrmListQuery::perPage($request)));
    }

    public function show(string $id): JsonResource
    {
        return new ($this->resource)($this->newQuery()->findOrFail($id));
    }

    public function destroy(string $id): Response
    {
        $row = ($this->model)::query()->findOrFail($id);

        // The code columns carry a DB unique index; tombstone them on soft
        // delete so a soft-deleted record does not permanently reserve its code
        // (validation frees the code via `whereNull('deleted_at')`).
        $this->tombstoneCodes($row);
        $row->save();
        $row->delete();

        return response()->noContent();
    }

    public function restore(string $id): JsonResource
    {
        /** @var Model $row */
        $row = $this->newQuery()->withTrashed()->findOrFail($id);
        $this->restoreCodes($row);
        $row->restore();

        return new ($this->resource)($row->refresh());
    }

    /**
     * Append a unique tombstone to any code column so the DB unique index does
     * not block a new record reusing a soft-deleted record's code.
     */
    protected function tombstoneCodes(Model $row): void
    {
        foreach (self::CODE_COLUMNS as $column) {
            $value = $row->getAttribute($column);

            if (is_string($value) && $value !== '' && ! str_contains($value, self::CODE_TOMBSTONE)) {
                $row->setAttribute($column, $value.self::CODE_TOMBSTONE.$row->getKey());
            }
        }
    }

    /** Strip the tombstone on restore when the original code is free again. */
    protected function restoreCodes(Model $row): void
    {
        foreach (self::CODE_COLUMNS as $column) {
            $value = (string) $row->getAttribute($column);

            if (preg_match('/^(.*)'.preg_quote(self::CODE_TOMBSTONE, '/').'\d+$/', $value, $matches) !== 1) {
                continue;
            }

            $original = $matches[1];
            $taken = ($this->model)::query()
                ->where($column, $original)
                ->whereKeyNot($row->getKey())
                ->exists();

            if (! $taken) {
                $row->setAttribute($column, $original);
            }
        }
    }

    protected function newQuery(): Builder
    {
        $query = ($this->model)::query();

        return $this->with === [] ? $query : $query->with($this->with);
    }

    /**
     * Entity-specific management index filters (e.g. branch_id, parent_id).
     *
     * @param  Builder<Model>  $query
     */
    protected function applyIndexFilters(Request $request, Builder $query): void {}

    protected function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->model), true);
    }
}
