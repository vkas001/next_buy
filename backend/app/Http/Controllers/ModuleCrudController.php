<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

/**
 * Shared CRUD pipeline for module reference entities.
 *
 * Subclasses declare the model FQCN, the resource class, search/order
 * columns and the validation rules. Controllers stay thin so every reference
 * entity behaves identically (list + search + is_active filter, show,
 * create, update, delete) and the response envelope matches the rest of the
 * kernel API. Failure responses never echo driver internals (R9/vague-error
 * policy): constraint conflicts map to a generic 422, anything else to a
 * generic 500, with the full throwable logged server-side.
 */
abstract class ModuleCrudController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    /** @var class-string<JsonResource> */
    protected string $resource;

    /** Human label used in messages, e.g. "Payment method". */
    protected string $label;

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** Ordering for index() — must reference real columns of the table. */
    protected array $orderBy = ['name'];

    /** Whether the entity's table carries an is_active column. */
    protected bool $supportsActiveFilter = true;

    /** Relations eager-loaded on read (list/show) and after write. */
    protected array $with = [];

    /**
     * @return array<string, mixed>
     */
    abstract protected function rules(?int $id = null): array;

    /**
     * Base query for this entity, with any declared eager loads applied.
     */
    protected function newQuery(): Builder
    {
        /** @var Builder $query */
        $query = ($this->model)::query();

        return $this->with === [] ? $query : $query->with($this->with);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->newQuery();

        if ($request->has('search')) {
            $search = (string) $request->search;
            $query->where(function (Builder $q) use ($search): void {
                foreach ($this->searchable as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        if ($this->supportsActiveFilter && $request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $this->applyFilters($request, $query);

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        foreach ($this->orderBy as $column) {
            $query->orderBy($column);
        }

        /** @var LengthAwarePaginator $rows */
        $rows = $query->paginate($perPage);

        return $this->respond($rows);
    }

    public function show(string $id): JsonResponse
    {
        $row = $this->newQuery()->findOrFail($id);

        return $this->respond($row);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        try {
            /** @var Model $row */
            $row = ($this->model)::create($validated);
            $row->load($this->with);

            return $this->respond($row, 201, $this->label.' created successfully');
        } catch (QueryException $e) {
            return $this->failQuery('create', $e);
        } catch (\Throwable $e) {
            Log::error('Failed to create '.$this->label, ['error' => $e->getMessage()]);

            return $this->fail($this->label.' could not be created.');
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $row = $this->newQuery()->findOrFail($id);
        $validated = $request->validate($this->rules((int) $id));

        if ($message = $this->guardWrite($row, $validated)) {
            return $this->fail($message, 422);
        }

        try {
            $row->update($validated);
            $row->refresh()->load($this->with);

            return $this->respond($row, 200, $this->label.' updated successfully');
        } catch (QueryException $e) {
            return $this->failQuery('update', $e);
        } catch (\Throwable $e) {
            Log::error('Failed to update '.$this->label, [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return $this->fail($this->label.' could not be updated.');
        }
    }

    public function destroy(string $id): JsonResponse
    {
        /** @var Model $row */
        $row = ($this->model)::findOrFail($id);

        if ($message = $this->guardDelete($row)) {
            return $this->fail($message, 422);
        }

        try {
            $row->delete();

            return response()->json([
                'success' => true,
                'message' => $this->label.' deleted successfully',
            ]);
        } catch (QueryException $e) {
            return $this->failQuery('delete', $e);
        } catch (\Throwable $e) {
            Log::error('Failed to delete '.$this->label, [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return $this->fail($this->label.' could not be deleted.');
        }
    }

    protected function applyFilters(Request $request, Builder $query): void {}

    /**
     * Reject writes that would change or remove a protected (seeded) row.
     * Returns a client-safe message, or null when the write is allowed.
     *
     * @param  array<string, mixed>  $data
     */
    protected function guardWrite(Model $row, ?array $data = null): ?string
    {
        if ($data !== null
            && $this->isProtected($row)
            && array_key_exists('code', $data)
            && (string) ($data['code'] ?? '') !== (string) $row->getAttribute('code')) {
            return 'The code of this seeded '.$this->label.' is a canonical reference and cannot be changed.';
        }

        return null;
    }

    protected function guardDelete(Model $row): ?string
    {
        if ($this->isProtected($row)) {
            return 'This is a seeded '.$this->label.' referenced by existing postings and cannot be deleted.';
        }

        return null;
    }

    protected function isProtected(Model $row): bool
    {
        return false;
    }

    protected function respond(mixed $payload, int $status = 200, ?string $message = null): JsonResponse
    {
        $resource = is_a($payload, LengthAwarePaginator::class)
            ? ($this->resource)::collection($payload)
            : new ($this->resource)($payload);

        return response()->json(
            array_filter([
                'success' => true,
                'message' => $message,
                'data' => $resource->resolve(),
            ], fn (mixed $v): bool => $v !== null),
            $status
        );
    }

    /**
     * Map integrity failures (unique/foreign-key) to a generic 422 without
     * leaking SQL internals; log the real error server-side.
     */
    protected function failQuery(string $action, QueryException $e): JsonResponse
    {
        Log::error("Failed to {$action} {$this->label}", [
            'error' => $e->getMessage(),
        ]);

        return $this->fail($this->label.' conflicts with an existing or referenced record.', 422);
    }

    protected function fail(string $message, int $status = 500): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
