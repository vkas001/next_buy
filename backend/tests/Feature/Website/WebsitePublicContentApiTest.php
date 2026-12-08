<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use Ibiz\Modules\Website\Enums\ContentStatus;
use Tests\TenantTestCase;

/**
 * Public content API: visibility boundary, filters/pagination, payload shape
 * and cross-company isolation for unauthenticated requests.
 */
class WebsitePublicContentApiTest extends TenantTestCase
{
    use InteractsWithWebsiteCompany;

    private const HOST = 'blog.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->installWebsiteModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->registerCompanyDomain(self::HOST);
        $this->createWebsiteSetting();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_only_published_visible_content_is_returned(): void
    {
        $visible = $this->createPost($this->company->id, [
            'slug' => 'visible-post',
            'title' => 'Visible',
            'status' => ContentStatus::Published,
            'published_at' => now()->subHour(),
        ]);

        $this->createPost($this->company->id, [
            'slug' => 'draft-post',
            'status' => ContentStatus::Draft,
            'published_at' => now()->subHour(),
        ]);
        $this->createPost($this->company->id, [
            'slug' => 'scheduled-post',
            'status' => ContentStatus::Scheduled,
            'published_at' => now()->addDay(),
        ]);
        $this->createPost($this->company->id, [
            'slug' => 'future-post',
            'status' => ContentStatus::Published,
            'published_at' => now()->addDay(),
        ]);
        $this->createPost($this->company->id, [
            'slug' => 'unpublished-post',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDays(2),
            'unpublished_at' => now()->subDay(),
        ]);
        $this->createPost($this->company->id, [
            'slug' => 'archived-post',
            'status' => ContentStatus::Archived,
            'published_at' => now()->subDay(),
        ]);

        $deleted = $this->createPost($this->company->id, [
            'slug' => 'deleted-post',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);
        $deleted->delete();

        $list = $this->getJson('http://'.self::HOST.'/api/public/website/posts');

        $list->assertOk();
        $list->assertJsonCount(1, 'data');
        $list->assertJsonPath('data.0.slug', 'visible-post');

        $this->getJson('http://'.self::HOST.'/api/public/website/posts/visible-post')->assertOk();
        $this->getJson('http://'.self::HOST.'/api/public/website/posts/draft-post')->assertNotFound();
        $this->getJson('http://'.self::HOST.'/api/public/website/posts/future-post')->assertNotFound();
        $this->getJson('http://'.self::HOST.'/api/public/website/posts/deleted-post')->assertNotFound();

        $this->assertNotNull($visible->id);
    }

    public function test_filters_and_featured_ordering(): void
    {
        $category = $this->createCategory($this->company->id, ['name' => 'News', 'slug' => 'news']);
        $tag = $this->createTag($this->company->id, ['name' => 'Laravel', 'slug' => 'laravel']);

        $first = $this->createPost($this->company->id, [
            'slug' => 'first-featured',
            'title' => 'First Featured',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
            'is_featured' => true,
            'sort_order' => 1,
        ]);
        $second = $this->createPost($this->company->id, [
            'slug' => 'second-featured',
            'title' => 'Second Featured',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
            'is_featured' => true,
            'sort_order' => 2,
        ]);

        $this->onCompany($this->company->id, function () use ($first, $second, $category, $tag): void {
            $first->categories()->sync([$category->id]);
            $second->tags()->sync([$tag->id]);
        });

        $byCategory = $this->getJson('http://'.self::HOST.'/api/public/website/posts?category=news');

        $byCategory->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'first-featured');

        $byTag = $this->getJson('http://'.self::HOST.'/api/public/website/posts?tag=laravel');

        $byTag->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'second-featured');

        $featured = $this->getJson('http://'.self::HOST.'/api/public/website/posts/featured');

        $featured->assertOk()->assertJsonCount(2, 'data');
        $featured->assertJsonPath('data.0.slug', 'first-featured');
        $featured->assertJsonPath('data.1.slug', 'second-featured');

        $none = $this->getJson('http://'.self::HOST.'/api/public/website/posts?featured=0');

        $none->assertOk()->assertJsonCount(0, 'data');

        $search = $this->getJson('http://'.self::HOST.'/api/public/website/posts?search=Second');

        $search->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'second-featured');
    }

    public function test_pagination_is_bounded(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->createPost($this->company->id, [
                'slug' => "page-post-{$i}",
                'title' => "Page Post {$i}",
                'status' => ContentStatus::Published,
                'published_at' => now()->subDay(),
            ]);
        }

        $paged = $this->getJson('http://'.self::HOST.'/api/public/website/posts?per_page=2');

        $paged->assertOk();
        $paged->assertJsonCount(2, 'data');
        $this->assertSame(2, $paged->json('meta.per_page'));

        $bounded = $this->getJson('http://'.self::HOST.'/api/public/website/posts?per_page=1000');

        $bounded->assertOk();
        $this->assertSame(100, $bounded->json('meta.per_page'));
    }

    public function test_public_payload_never_exposes_internal_fields(): void
    {
        $post = $this->createPost($this->company->id, [
            'slug' => 'payload-post',
            'title' => 'Payload Post',
            'body' => '<p>Hello</p><script>alert(1)</script>',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);

        $this->onCompany($this->company->id, function () use ($post): void {
            $post->forceFill(['created_by' => 123, 'updated_by' => 456])->save();
        });

        $response = $this->getJson('http://'.self::HOST.'/api/public/website/posts/payload-post');

        $response->assertOk();

        $data = $response->json('data');

        foreach (['status', 'created_by', 'updated_by', 'deleted_at', 'sort_order'] as $internal) {
            $this->assertArrayNotHasKey($internal, $data, "Public payload must not expose [{$internal}].");
        }

        $this->assertSame('payload-post', $data['slug']);
        $this->assertArrayHasKey('seo', $data);
        $this->assertStringNotContainsString('<script', (string) $data['body']);
    }

    public function test_public_slug_lookup_cannot_cross_companies(): void
    {
        $this->createPost($this->company->id, [
            'slug' => 'company-a-post',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);

        $companyB = $this->provisionSecondCompany();
        $hostB = 'portfolio.example.test';
        $this->registerCompanyDomain($hostB, $companyB);

        $this->createPost((int) $companyB->id, [
            'slug' => 'company-b-post',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);

        // Company B's post is invisible from company A's host.
        $this->getJson('http://'.self::HOST.'/api/public/website/posts/company-b-post')->assertNotFound();

        // Company A's post is invisible from company B's host.
        $this->getJson('http://'.$hostB.'/api/public/website/posts/company-a-post')->assertNotFound();

        // Each host only serves its own company's content.
        $this->getJson('http://'.self::HOST.'/api/public/website/posts')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'company-a-post');

        $this->getJson('http://'.$hostB.'/api/public/website/posts')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'company-b-post');
    }

    public function test_categories_are_typed_and_active_only(): void
    {
        $this->createCategory($this->company->id, ['content_type' => 'blog', 'name' => 'Blog Cat', 'slug' => 'blog-cat']);
        $this->createCategory($this->company->id, ['content_type' => 'blog', 'name' => 'Hidden Cat', 'slug' => 'hidden-cat', 'is_active' => false]);
        $this->createCategory($this->company->id, ['content_type' => 'project', 'name' => 'Project Cat', 'slug' => 'project-cat']);

        $this->getJson('http://'.self::HOST.'/api/public/website/categories?type=blog')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'blog-cat');

        $this->getJson('http://'.self::HOST.'/api/public/website/categories?type=project')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'project-cat');

        $this->getJson('http://'.self::HOST.'/api/public/website/categories?type=evil')
            ->assertStatus(422);
    }
}
