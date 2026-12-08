<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use Ibiz\Modules\Website\Enums\ContactSubmissionStatus;
use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Ibiz\Modules\Website\Models\WebsiteContactSubmission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

/**
 * Website dashboard aggregate: one request returns the metric counts and the
 * recent rows, and each metric is gated by its own resource view permission.
 */
class WebsiteDashboardApiTest extends TenantTestCase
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

    public function test_dashboard_returns_aggregate_counts_and_recent_rows(): void
    {
        $companyId = (int) $this->company->id;

        $this->createPost($companyId, [
            'title' => 'Published Post',
            'status' => ContentStatus::Published,
            'published_at' => now(),
        ]);
        $this->createPost($companyId, ['title' => 'Draft Post']);

        $this->createProject($companyId, [
            'title' => 'Published Project',
            'status' => ContentStatus::Published,
            'published_at' => now(),
        ]);
        $this->createProject($companyId, ['title' => 'Draft Project']);

        $this->createCategory($companyId);
        $this->createCategory($companyId, ['content_type' => WebsiteCategory::TYPE_PROJECT]);
        $this->createTag($companyId);

        $this->createTestimonial($companyId, [
            'status' => ContentStatus::Published,
            'published_at' => now(),
        ]);

        $this->onCompany($companyId, function (): void {
            WebsiteContactSubmission::create([
                'name' => 'New Lead',
                'email' => 'lead@example.test',
                'message' => 'Please call me.',
                'status' => ContactSubmissionStatus::New,
                'submitted_at' => now(),
            ]);
            WebsiteContactSubmission::create([
                'name' => 'Read Lead',
                'email' => 'read@example.test',
                'message' => 'Handled.',
                'status' => ContactSubmissionStatus::Read,
                'submitted_at' => now(),
            ]);
        });

        $response = $this->authCompany()->getJson('/api/company/website/dashboard');

        $response->assertOk()->assertJsonPath('success', true);

        $response->assertJsonPath('data.counts.posts', 2);
        $response->assertJsonPath('data.counts.published_posts', 1);
        $response->assertJsonPath('data.counts.draft_posts', 1);
        $response->assertJsonPath('data.counts.projects', 2);
        $response->assertJsonPath('data.counts.published_projects', 1);
        $response->assertJsonPath('data.counts.blog_categories', 1);
        $response->assertJsonPath('data.counts.project_categories', 1);
        $response->assertJsonPath('data.counts.tags', 1);
        $response->assertJsonPath('data.counts.testimonials', 1);
        $response->assertJsonPath('data.counts.published_testimonials', 1);
        $response->assertJsonPath('data.counts.contact_submissions', 2);
        $response->assertJsonPath('data.counts.new_contact_submissions', 1);

        $response->assertJsonCount(2, 'data.recent_posts');
        $response->assertJsonCount(2, 'data.recent_submissions');
        $this->assertNotEmpty($response->json('data.recent_posts.0.title'));
    }

    public function test_dashboard_masks_metrics_the_user_cannot_view(): void
    {
        [$token, $viewer] = $this->createUserWithRole($this->managerRole, 'dashboard_viewer');
        $this->withinTenant(function () use ($viewer): void {
            $viewer->syncPermissions(['website_post:view']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $this->createPost((int) $this->company->id, ['title' => 'Visible Post']);
        $this->createProject((int) $this->company->id, ['title' => 'Hidden Project']);

        $response = $this->withCompanyToken($token)->getJson('/api/company/website/dashboard');

        $response->assertOk();
        // Post metrics are allowed; unpermitted resources must not be exposed.
        $response->assertJsonPath('data.counts.posts', 1);
        $response->assertJsonPath('data.counts.projects', null);
        $response->assertJsonPath('data.counts.tags', null);
        $response->assertJsonPath('data.counts.contact_submissions', null);
        $response->assertJsonPath('data.recent_submissions', []);
    }
}
