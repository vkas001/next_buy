<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Tests\TenantTestCase;

/**
 * W4 projects + testimonials: management CRUD/publish and the public portfolio
 * API (including featured ordering and payload safety).
 */
class WebsiteProjectTestimonialApiTest extends TenantTestCase
{
    use InteractsWithWebsiteCompany;

    private const HOST = 'portfolio.example.test';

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

    public function test_project_crud_publish_and_public_visibility(): void
    {
        $category = $this->createCategory($this->company->id, [
            'content_type' => 'project',
            'name' => 'Web',
            'slug' => 'web',
        ]);
        $tag = $this->createTag($this->company->id, ['slug' => 'laravel']);

        $create = $this->authCompany()->postJson('/api/company/website/projects', [
            'title' => 'Acme Rebuild',
            'summary' => 'A rebuild',
            'description' => '<p>Details</p><script>alert(1)</script>',
            'client_name' => 'Acme',
            'completed_on' => '2026-01-31',
            'external_url' => 'https://acme.example.test',
            'is_featured' => true,
            'sort_order' => 1,
            'category_ids' => [$category->id],
            'tag_ids' => [$tag->id],
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.slug', 'acme-rebuild');
        $create->assertJsonPath('data.status', 'draft');
        $this->assertStringNotContainsString('<script', (string) $create->json('data.description'));

        $id = (int) $create->json('data.id');

        // Draft is not public yet.
        $this->getJson('http://'.self::HOST.'/api/public/website/projects/acme-rebuild')->assertNotFound();

        $this->authCompany()->postJson("/api/company/website/projects/{$id}/publish")->assertOk();

        $this->getJson('http://'.self::HOST.'/api/public/website/projects/acme-rebuild')
            ->assertOk()
            ->assertJsonPath('data.title', 'Acme Rebuild')
            ->assertJsonPath('data.client_name', 'Acme');

        $this->getJson('http://'.self::HOST.'/api/public/website/projects/featured')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('http://'.self::HOST.'/api/public/website/categories?type=project')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'web');

        // Unpublish removes it from the public list.
        $this->authCompany()->postJson("/api/company/website/projects/{$id}/unpublish")->assertOk();

        $this->getJson('http://'.self::HOST.'/api/public/website/projects')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_project_list_filters_and_featured_ordering(): void
    {
        $first = $this->createProject($this->company->id, [
            'slug' => 'first-project',
            'title' => 'First Project',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
            'is_featured' => true,
            'sort_order' => 1,
        ]);
        $second = $this->createProject($this->company->id, [
            'slug' => 'second-project',
            'title' => 'Second Project',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
            'is_featured' => true,
            'sort_order' => 2,
        ]);

        $category = $this->createCategory($this->company->id, [
            'content_type' => 'project',
            'slug' => 'mobile',
        ]);

        $this->onCompany($this->company->id, fn () => $first->categories()->sync([$category->id]));

        $this->getJson('http://'.self::HOST.'/api/public/website/projects?category=mobile')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'first-project');

        $featured = $this->getJson('http://'.self::HOST.'/api/public/website/projects/featured');

        $featured->assertOk();
        $featured->assertJsonPath('data.0.slug', 'first-project');
        $featured->assertJsonPath('data.1.slug', 'second-project');

        $this->assertNotNull($second->id);
    }

    public function test_testimonial_management_and_public_payload_safety(): void
    {
        $project = $this->createProject($this->company->id, [
            'slug' => 'linked-project',
            'status' => ContentStatus::Published,
            'published_at' => now()->subDay(),
        ]);

        $create = $this->authCompany()->postJson('/api/company/website/testimonials', [
            'name' => 'Jane Client',
            'role' => 'CTO',
            'organization' => 'Acme',
            'quote' => 'Outstanding delivery.',
            'rating' => 5,
            'source_label' => 'Google',
            'project_id' => $project->id,
            'is_featured' => true,
            'sort_order' => 1,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.status', 'draft');
        $create->assertJsonPath('data.project_id', $project->id);

        $id = (int) $create->json('data.id');

        // Draft testimonials are not public.
        $this->getJson('http://'.self::HOST.'/api/public/website/testimonials')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->authCompany()->postJson("/api/company/website/testimonials/{$id}/publish")->assertOk();

        $response = $this->getJson('http://'.self::HOST.'/api/public/website/testimonials');
        $response->assertOk()->assertJsonCount(1, 'data');

        $data = $response->json('data.0');

        foreach (['status', 'created_by', 'updated_by', 'deleted_at', 'internal_notes', 'moderation_status'] as $internal) {
            $this->assertArrayNotHasKey($internal, $data, "Public testimonial must not expose [{$internal}].");
        }

        $this->assertSame('Jane Client', $data['name']);
        $this->assertSame('linked-project', $data['project']['slug']);

        $this->getJson('http://'.self::HOST.'/api/public/website/testimonials/featured')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_project_and_testimonial_writes_require_permissions(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'portfolio-no-perms');

        $this->withCompanyToken($token)
            ->postJson('/api/company/website/projects', ['title' => 'Nope'])
            ->assertForbidden();

        $this->withCompanyToken($token)
            ->postJson('/api/company/website/testimonials', ['name' => 'Nope', 'quote' => 'Nope'])
            ->assertForbidden();

        $this->assertSame(0, $this->onCompany($this->company->id, fn (): int => WebsiteProject::query()->count()));
        $this->assertSame(0, $this->onCompany($this->company->id, fn (): int => WebsiteTestimonial::query()->count()));
    }
}
