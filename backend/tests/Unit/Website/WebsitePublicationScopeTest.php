<?php

declare(strict_types=1);

namespace Tests\Unit\Website;

use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Traits\WebsitePublishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * Publication visibility at the boundary timestamps (plan §2.5).
 *
 * Uses a throwaway model on the default sqlite connection so the shared scope
 * and mutators are exercised without the company-tier stack.
 */
class WebsitePublicationScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('website_publishable_test', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('unpublished_at')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_published_content_within_the_window_is_visible(): void
    {
        $row = $this->make([
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);

        $this->assertTrue(WebsitePublishableTestModel::query()->publiclyVisible()->whereKey($row->id)->exists());
    }

    public function test_future_published_at_is_not_visible(): void
    {
        $row = $this->make([
            'status' => ContentStatus::Published,
            'published_at' => now()->addDay(),
        ]);

        $this->assertFalse(WebsitePublishableTestModel::query()->publiclyVisible()->whereKey($row->id)->exists());
    }

    public function test_draft_scheduled_and_archived_are_not_visible(): void
    {
        foreach ([ContentStatus::Draft, ContentStatus::Scheduled, ContentStatus::Archived] as $status) {
            $row = $this->make([
                'status' => $status,
                'published_at' => now()->subDay(),
            ]);

            $this->assertFalse(
                WebsitePublishableTestModel::query()->publiclyVisible()->whereKey($row->id)->exists(),
                "Status [{$status->value}] must not be publicly visible.",
            );
        }
    }

    public function test_unpublished_at_boundary_excludes_after_and_allows_before(): void
    {
        $active = $this->make([
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
            'unpublished_at' => now()->addDay(),
        ]);

        $ended = $this->make([
            'status' => ContentStatus::Published,
            'published_at' => now()->subDays(2),
            'unpublished_at' => now()->subDay(),
        ]);

        $ids = WebsitePublishableTestModel::query()->publiclyVisible()->pluck('id')->all();

        $this->assertContains($active->id, $ids);
        $this->assertNotContains($ended->id, $ids);
    }

    public function test_soft_deleted_content_is_never_visible(): void
    {
        $row = $this->make([
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);

        $row->delete();

        $this->assertFalse(WebsitePublishableTestModel::query()->publiclyVisible()->whereKey($row->id)->exists());
        $this->assertFalse($row->fresh()?->isPubliclyVisibleAt() ?? false);
    }

    public function test_is_publicly_visible_at_respects_the_exact_boundaries(): void
    {
        $publishedAt = now()->subHour();
        $unpublishedAt = now()->addHour();

        $row = $this->make([
            'status' => ContentStatus::Published,
            'published_at' => $publishedAt,
            'unpublished_at' => $unpublishedAt,
        ]);

        $this->assertFalse($row->isPubliclyVisibleAt($publishedAt->copy()->subSecond()));
        $this->assertTrue($row->isPubliclyVisibleAt($publishedAt));
        $this->assertTrue($row->isPubliclyVisibleAt($publishedAt->copy()->addMinute()));
        // unpublished_at is an exclusive boundary.
        $this->assertFalse($row->isPubliclyVisibleAt($unpublishedAt));
    }

    public function test_publish_unpublish_and_archive_transition_the_lifecycle(): void
    {
        $publishedAt = now()->subDay();
        $row = $this->make(['status' => ContentStatus::Draft]);

        $row->publish($publishedAt);
        $row->refresh();

        $this->assertSame(ContentStatus::Published, $row->status);
        $this->assertTrue($row->isPubliclyVisibleAt($publishedAt->copy()->addMinute()));

        $row->unpublish();
        $row->refresh();

        $this->assertSame(ContentStatus::Draft, $row->status);
        $this->assertFalse($row->isPubliclyVisibleAt());
        $this->assertNotNull($row->unpublished_at);

        $row->archive();
        $this->assertSame(ContentStatus::Archived, $row->status);
    }

    public function test_deleted_content_cannot_be_published(): void
    {
        $row = $this->make(['status' => ContentStatus::Draft]);
        $row->delete();

        $this->expectException(LogicException::class);

        $row->publish();
    }

    public function test_featured_scope_only_returns_featured_rows(): void
    {
        $featured = $this->make(['status' => ContentStatus::Published, 'published_at' => now()->subDay(), 'is_featured' => true]);
        $this->make(['status' => ContentStatus::Published, 'published_at' => now()->subDay(), 'is_featured' => false]);

        $ids = WebsitePublishableTestModel::query()->publiclyVisible()->featured()->pluck('id')->all();

        $this->assertSame([$featured->id], $ids);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function make(array $attributes): WebsitePublishableTestModel
    {
        return WebsitePublishableTestModel::create($attributes);
    }
}

class WebsitePublishableTestModel extends Model
{
    use SoftDeletes, WebsitePublishable;

    protected $table = 'website_publishable_test';

    protected $guarded = [];

    protected $casts = [
        'status' => ContentStatus::class,
        'published_at' => 'datetime',
        'unpublished_at' => 'datetime',
        'is_featured' => 'boolean',
    ];
}
