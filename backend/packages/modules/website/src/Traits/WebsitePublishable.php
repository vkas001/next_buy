<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Traits;

use Ibiz\Modules\Website\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Shared publication lifecycle + public visibility scope for website content
 * (plan §2.5).
 *
 * `scopePubliclyVisible()` is the single definition of "publicly visible":
 *   status = published AND published_at <= now AND
 *   (unpublished_at IS NULL OR unpublished_at > now)
 * Soft-deleted rows are excluded by the model's SoftDeletes global scope, so
 * a deleted record can never leak through a public query.
 *
 * The mutators refuse to run on a soft-deleted row so a trashed record cannot
 * be silently republished without restoring it first.
 *
 * @mixin Model
 */
trait WebsitePublishable
{
    public function scopePubliclyVisible(Builder $query): Builder
    {
        $now = Carbon::now();

        return $query
            ->where('status', ContentStatus::Published->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->where(function (Builder $window) use ($now): void {
                $window->whereNull('unpublished_at')
                    ->orWhere('unpublished_at', '>', $now);
            });
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * Whether this row would be returned by the public visibility scope at the
     * given instant.
     */
    public function isPubliclyVisibleAt(?\DateTimeInterface $at = null): bool
    {
        if (method_exists($this, 'trashed') && $this->trashed()) {
            return false;
        }

        $at = $at === null ? Carbon::now() : Carbon::instance($at);

        if ($this->statusValue() !== ContentStatus::Published->value) {
            return false;
        }

        $publishedAt = $this->published_at;

        if ($publishedAt === null || $publishedAt->greaterThan($at)) {
            return false;
        }

        $unpublishedAt = $this->unpublished_at;

        return $unpublishedAt === null || $unpublishedAt->greaterThan($at);
    }

    public function publish(?\DateTimeInterface $publishedAt = null): static
    {
        $this->guardNotTrashed();

        $at = $publishedAt === null ? Carbon::now() : Carbon::instance($publishedAt);

        $this->forceFill([
            'status' => ContentStatus::Published,
            'published_at' => $this->published_at ?? $at,
            'unpublished_at' => null,
        ])->save();

        return $this;
    }

    public function unpublish(?\DateTimeInterface $at = null): static
    {
        $this->guardNotTrashed();

        $this->forceFill([
            'status' => ContentStatus::Draft,
            'unpublished_at' => $at === null ? Carbon::now() : Carbon::instance($at),
        ])->save();

        return $this;
    }

    public function archive(?\DateTimeInterface $at = null): static
    {
        $this->guardNotTrashed();

        $this->forceFill([
            'status' => ContentStatus::Archived,
            'unpublished_at' => $at === null ? Carbon::now() : Carbon::instance($at),
        ])->save();

        return $this;
    }

    protected function guardNotTrashed(): void
    {
        if (method_exists($this, 'trashed') && $this->trashed()) {
            throw new LogicException('Deleted website content must be restored before it can be published.');
        }
    }

    protected function statusValue(): string
    {
        $status = $this->getAttribute('status');

        return $status instanceof ContentStatus ? $status->value : (string) $status;
    }
}
