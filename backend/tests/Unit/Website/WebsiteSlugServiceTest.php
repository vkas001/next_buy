<?php

declare(strict_types=1);

namespace Tests\Unit\Website;

use Ibiz\Modules\Website\Services\WebsiteSlugService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Slug normalization, per-scope uniqueness and the soft-delete restore policy.
 */
class WebsiteSlugServiceTest extends TestCase
{
    private WebsiteSlugService $slugs;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('website_slug_test_items', function (Blueprint $table): void {
            $table->id();
            $table->string('slug');
            $table->string('content_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->slugs = new WebsiteSlugService;
    }

    public function test_normalize_produces_lowercase_url_safe_slugs(): void
    {
        $this->assertSame('hello-world', $this->slugs->normalize('  Hello   World! '));
        $this->assertSame('cafe-au-lait', $this->slugs->normalize('Café au Lait'));
        $this->assertSame('a-b-c', $this->slugs->normalize('a///b___c'));
        $this->assertSame('foo-2024-bar', $this->slugs->normalize('Foo & 2024 — Bar'));
        $this->assertSame('', $this->slugs->normalize('!!!'));
    }

    public function test_unique_appends_numeric_suffixes_on_collision(): void
    {
        WebsiteSlugTestItem::create(['slug' => 'hello-world']);

        $this->assertSame('hello-world-2', $this->slugs->unique(WebsiteSlugTestItem::class, 'Hello World'));
        WebsiteSlugTestItem::create(['slug' => 'hello-world-2']);

        $this->assertSame('hello-world-3', $this->slugs->unique(WebsiteSlugTestItem::class, 'Hello World'));
    }

    public function test_unique_uses_the_fallback_for_empty_sources(): void
    {
        $this->assertSame('item', $this->slugs->unique(WebsiteSlugTestItem::class, '!!!'));
        WebsiteSlugTestItem::create(['slug' => 'item']);

        $this->assertSame('item-2', $this->slugs->unique(WebsiteSlugTestItem::class, '???'));
    }

    public function test_a_soft_deleted_slug_stays_reserved_so_restore_is_safe(): void
    {
        $existing = WebsiteSlugTestItem::create(['slug' => 'reserved-slug']);
        $existing->delete();

        $this->assertSame('reserved-slug-2', $this->slugs->unique(WebsiteSlugTestItem::class, 'Reserved Slug'));
    }

    public function test_unique_ignores_the_row_being_updated(): void
    {
        $existing = WebsiteSlugTestItem::create(['slug' => 'my-slug']);

        $this->assertSame(
            'my-slug',
            $this->slugs->unique(WebsiteSlugTestItem::class, 'My Slug', (int) $existing->id),
        );
    }

    public function test_constraints_scope_uniqueness(): void
    {
        WebsiteSlugTestItem::create(['slug' => 'shared', 'content_type' => 'blog']);

        $this->assertSame('shared', $this->slugs->unique(
            WebsiteSlugTestItem::class,
            'Shared',
            null,
            ['content_type' => 'project'],
        ));
    }

    public function test_assert_available_for_restore_fails_when_another_row_owns_the_slug(): void
    {
        WebsiteSlugTestItem::create(['slug' => 'taken']);
        $trashed = WebsiteSlugTestItem::create(['slug' => 'other']);
        $trashed->delete();

        $this->expectException(ValidationException::class);

        $this->slugs->assertAvailableForRestore(WebsiteSlugTestItem::class, 'taken', (int) $trashed->id);
    }

    public function test_assert_available_for_restore_passes_when_the_slug_is_free(): void
    {
        $trashed = WebsiteSlugTestItem::create(['slug' => 'free']);
        $trashed->delete();

        $this->slugs->assertAvailableForRestore(WebsiteSlugTestItem::class, 'free', (int) $trashed->id);

        $this->assertTrue(true);
    }
}

class WebsiteSlugTestItem extends Model
{
    use SoftDeletes;

    protected $table = 'website_slug_test_items';

    protected $guarded = [];
}
