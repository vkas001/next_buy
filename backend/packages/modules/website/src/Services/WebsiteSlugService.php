<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * URL-safe slug generation with per-company uniqueness (plan §9).
 *
 * Normalisation lowercases, transliterates and collapses every non
 * alphanumeric run to a single dash. Uniqueness is always evaluated against
 * the whole table *including soft-deleted rows*: a trashed row keeps its slug
 * reserved so a restore can never collide with a newer row. Slugs are unique
 * per company implicitly — the model's CompanyScoped connection already scopes
 * every query to the active company database.
 */
class WebsiteSlugService
{
    public const MAX_LENGTH = 160;

    public const FALLBACK = 'item';

    public function normalize(string $source): string
    {
        $value = Str::ascii(trim($source));
        $value = mb_strtolower($value);
        $value = (string) preg_replace('/[^a-z0-9]+/', '-', $value);
        $value = trim($value, '-');

        if (mb_strlen($value) > self::MAX_LENGTH) {
            $value = rtrim(mb_substr($value, 0, self::MAX_LENGTH), '-');
        }

        return $value;
    }

    /**
     * Build a slug that is unique for the model (and any additional equality
     * constraints such as `content_type`), appending -2, -3, … on collision.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $constraints
     */
    public function unique(string $modelClass, string $source, ?int $ignoreId = null, array $constraints = []): string
    {
        $base = $this->normalize($source);

        if ($base === '') {
            $base = self::FALLBACK;
        }

        $candidate = $base;
        $suffix = 1;

        while ($this->slugExists($modelClass, $candidate, $ignoreId, $constraints)) {
            $suffix++;
            $candidate = $this->appendSuffix($base, $suffix);
        }

        return $candidate;
    }

    /**
     * Guard a restore: if another row already owns the slug (e.g. the unique
     * index was bypassed), fail loudly instead of raising a driver error.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $constraints
     */
    public function assertAvailableForRestore(string $modelClass, string $slug, int $ignoreId, array $constraints = []): void
    {
        if ($this->slugExists($modelClass, $slug, $ignoreId, $constraints)) {
            throw ValidationException::withMessages([
                'slug' => ['The slug is already in use by another record and cannot be restored.'],
            ]);
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $constraints
     */
    protected function slugExists(string $modelClass, string $slug, ?int $ignoreId, array $constraints): bool
    {
        $query = $this->newQuery($modelClass);

        foreach ($constraints as $column => $value) {
            $value === null
                ? $query->whereNull($column)
                : $query->where($column, $value);
        }

        $query->where('slug', $slug);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function newQuery(string $modelClass): Builder
    {
        $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);

        return $usesSoftDeletes
            ? $modelClass::withTrashed()
            : $modelClass::query();
    }

    protected function appendSuffix(string $base, int $suffix): string
    {
        $suffix = '-'.$suffix;
        $room = self::MAX_LENGTH - mb_strlen($suffix);

        return mb_substr($base, 0, max(1, $room)).$suffix;
    }
}
