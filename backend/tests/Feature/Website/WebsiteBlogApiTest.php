<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use Ibiz\Modules\Website\Models\WebsitePost;
use Tests\TenantTestCase;

/**
 * W3 blog management API: CRUD, publish lifecycle, slug uniqueness,
 * permissions, list contract and cross-company isolation.
 */
class WebsiteBlogApiTest extends TenantTestCase
{
    use InteractsWithWebsiteCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installWebsiteModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_post_crud_sanitizes_body_and_seo_and_manages_the_lifecycle(): void
    {
        $category = $this->createCategory($this->company->id);
        $tag = $this->createTag($this->company->id);

        $create = $this->authCompany()->postJson('/api/company/website/posts', [
            'title' => 'Hello World',
            'excerpt' => 'Short excerpt',
            'body' => '<p>Safe</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>',
            'status' => 'draft',
            'is_featured' => true,
            'category_ids' => [$category->id],
            'tag_ids' => [$tag->id],
            'seo' => [
                'title' => 'SEO title',
                'canonical_url' => 'javascript:alert(1)',
                'robots' => 'index,follow,evil',
            ],
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.slug', 'hello-world');
        $create->assertJsonPath('data.status', 'draft');
        $create->assertJsonPath('data.seo.robots', 'index,follow');
        $this->assertNull($create->json('data.seo.canonical_url'));

        $body = (string) $create->json('data.body');
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertCount(1, $create->json('data.categories'));
        $this->assertCount(1, $create->json('data.tags'));

        $id = (int) $create->json('data.id');

        $publish = $this->authCompany()->postJson("/api/company/website/posts/{$id}/publish");

        $publish->assertOk();
        $publish->assertJsonPath('data.status', 'published');
        $this->assertNotNull($publish->json('data.published_at'));

        $unpublish = $this->authCompany()->postJson("/api/company/website/posts/{$id}/unpublish");

        $unpublish->assertOk();
        $unpublish->assertJsonPath('data.status', 'draft');
        $this->assertNotNull($unpublish->json('data.unpublished_at'));

        $this->authCompany()->deleteJson("/api/company/website/posts/{$id}")->assertNoContent();

        $this->authCompany()->getJson('/api/company/website/posts')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->authCompany()->getJson('/api/company/website/posts?with_trashed=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->authCompany()->postJson("/api/company/website/posts/{$id}/restore")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_slugs_are_unique_per_company(): void
    {
        $first = $this->authCompany()->postJson('/api/company/website/posts', ['title' => 'Same Title']);
        $second = $this->authCompany()->postJson('/api/company/website/posts', ['title' => 'Same Title']);

        $first->assertCreated()->assertJsonPath('data.slug', 'same-title');
        $second->assertCreated()->assertJsonPath('data.slug', 'same-title-2');

        $this->authCompany()->postJson('/api/company/website/posts', [
            'title' => 'Another',
            'slug' => 'same-title',
        ])->assertStatus(422)->assertJsonValidationErrors('slug');
    }

    public function test_post_list_supports_pagination_search_status_and_allowlisted_sort(): void
    {
        $this->createPost($this->company->id, ['title' => 'Bravo', 'slug' => 'bravo', 'status' => 'draft']);
        $this->createPost($this->company->id, ['title' => 'Alpha', 'slug' => 'alpha', 'status' => 'published']);
        $this->createPost($this->company->id, ['title' => 'Charlie', 'slug' => 'charlie', 'status' => 'draft']);

        $paged = $this->authCompany()->getJson('/api/company/website/posts?per_page=2');

        $paged->assertOk();
        $paged->assertJsonCount(2, 'data');
        $this->assertSame(2, $paged->json('meta.per_page'));
        $this->assertSame(3, $paged->json('meta.total'));

        $sorted = $this->authCompany()->getJson('/api/company/website/posts?sort_by=title&sort_dir=asc');

        $sorted->assertOk()->assertJsonPath('data.0.title', 'Alpha');

        $filtered = $this->authCompany()->getJson('/api/company/website/posts?status=draft');

        $filtered->assertOk()->assertJsonCount(2, 'data');

        $searched = $this->authCompany()->getJson('/api/company/website/posts?search=Bravo');

        $searched->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Bravo');

        // A non-allowlisted sort silently falls back instead of erroring.
        $this->authCompany()->getJson('/api/company/website/posts?sort_by=body;drop')
            ->assertOk();
    }

    public function test_post_writes_require_the_post_permissions(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'blog-no-perms');

        $this->withCompanyToken($token)->getJson('/api/company/website/posts')->assertForbidden();
        $this->withCompanyToken($token)
            ->postJson('/api/company/website/posts', ['title' => 'Nope'])
            ->assertForbidden();

        $this->assertSame(0, $this->onCompany($this->company->id, fn (): int => WebsitePost::query()->count()));
    }

    public function test_categories_and_tags_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/website/categories', [
            'content_type' => 'blog',
            'name' => 'Announcements',
            'description' => 'News',
        ]);

        $create->assertCreated()->assertJsonPath('data.slug', 'announcements');
        $id = (int) $create->json('data.id');

        // Same slug is allowed for a different content type.
        $this->authCompany()->postJson('/api/company/website/categories', [
            'content_type' => 'project',
            'name' => 'Announcements',
        ])->assertCreated()->assertJsonPath('data.slug', 'announcements');

        // An explicit duplicate slug for the same content type is rejected.
        $this->authCompany()->postJson('/api/company/website/categories', [
            'content_type' => 'blog',
            'name' => 'Announcements Again',
            'slug' => 'announcements',
        ])->assertStatus(422)->assertJsonValidationErrors('slug');

        $this->authCompany()->putJson("/api/company/website/categories/{$id}", ['name' => 'News'])
            ->assertOk()
            ->assertJsonPath('data.name', 'News');

        $this->authCompany()->getJson('/api/company/website/categories?content_type=project')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->authCompany()->deleteJson("/api/company/website/categories/{$id}")->assertNoContent();

        $this->authCompany()->getJson('/api/company/website/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $tag = $this->authCompany()->postJson('/api/company/website/tags', ['name' => 'Laravel']);

        $tag->assertCreated()->assertJsonPath('data.slug', 'laravel');
        $tagId = (int) $tag->json('data.id');

        $this->authCompany()->putJson("/api/company/website/tags/{$tagId}", ['name' => 'PHP'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'laravel');

        $this->authCompany()->deleteJson("/api/company/website/tags/{$tagId}")->assertNoContent();
    }

    public function test_cross_company_management_access_is_denied_and_data_is_isolated(): void
    {
        $companyB = $this->provisionSecondCompany();
        $postB = $this->createPost((int) $companyB->id, ['title' => 'Company B Post']);

        // The management user is not assigned to company B.
        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $companyB->id)
            ->getJson('/api/company/website/posts')
            ->assertForbidden();

        $ids = collect($this->authCompany()->getJson('/api/company/website/posts')->json('data'))->pluck('id')->all();

        $this->assertNotContains($postB->id, $ids);
    }
}
