<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use App\Models\User;
use App\Services\Modules\ModuleManifestParser;
use Ibiz\Modules\Website\WebsiteServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * W1/W2 company-tier website module: installability, company migration, and
 * the authenticated settings management API.
 */
class WebsiteModuleApiTest extends TenantTestCase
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

    public function test_module_manifest_is_valid_and_provider_is_discovered(): void
    {
        $base = base_path('packages/modules/website');

        $manifest = app(ModuleManifestParser::class)->parse($base);

        $this->assertSame('website', $manifest['key']);
        $this->assertSame('Website', $manifest['name']);
        $this->assertSame(['company'], $manifest['realms']);
        $this->assertSame('WebsiteAdmin', $manifest['component_name']);
        $this->assertSame('1.0.0', $manifest['version']);
        $this->assertFalse($manifest['is_system']);
        $this->assertSame('company', $manifest['install_scope']);
        $this->assertTrue($manifest['has_company_migrations']);
        $this->assertFalse($manifest['has_tenant_migrations']);
        $this->assertFalse($manifest['has_central_migrations']);
        $this->assertFalse($manifest['multi_instance']);
        $this->assertSame(['website_'], $manifest['table_prefixes']);

        $permissions = app(ModuleManifestParser::class)->parsePermissions($base);

        $this->assertContains('website_settings:view', $permissions);
        $this->assertContains('website_settings:edit', $permissions);
        $this->assertContains('website_post:publish', $permissions);
        $this->assertContains('website_contact_submission:delete', $permissions);

        $this->assertNotNull(app()->getProvider(WebsiteServiceProvider::class));
    }

    public function test_company_migration_creates_website_tables(): void
    {
        $this->assertTrue(Schema::connection('company')->hasTable('website_settings'));

        $columns = Schema::connection('company')->getColumnListing('website_settings');

        foreach ([
            'site_name', 'site_tagline', 'locale', 'timezone', 'contact_email',
            'contact_phone', 'contact_address', 'social_links',
            'analytics_settings', 'robots_index', 'robots_follow', 'is_active',
        ] as $column) {
            $this->assertContains($column, $columns, "website_settings is missing [{$column}].");
        }

        $this->assertTrue(Schema::connection('company')->hasTable('website_core_marker'));
    }

    public function test_routes_are_registered_with_the_expected_prefixes_and_middleware(): void
    {
        $management = Route::getRoutes()->getByName('website.settings.update');

        $this->assertNotNull($management);
        $this->assertSame('api/company/website/settings', $management->uri());
        $this->assertContains('module.enabled:website', $management->gatherMiddleware());
        $this->assertContains('permission:website_settings:edit', $management->gatherMiddleware());

        $public = Route::getRoutes()->getByName('website.public.context');

        $this->assertNotNull($public);
        $this->assertSame('api/public/website/context', $public->uri());

        $publicMiddleware = $public->gatherMiddleware();

        $this->assertContains('throttle:public-website', $publicMiddleware);
        $this->assertNotContains('auth:api', $publicMiddleware);
        $this->assertNotContains('module.enabled:website', $publicMiddleware);
    }

    public function test_settings_can_be_read_and_updated_for_the_active_company(): void
    {
        $show = $this->authCompany()->getJson('/api/company/website/settings');

        $show->assertOk();
        $this->assertNull($show->json('data.site_name'));
        $this->assertSame('en', $show->json('data.locale'));
        $this->assertTrue($show->json('data.is_active'));

        $update = $this->authCompany()->putJson('/api/company/website/settings', [
            'site_name' => 'Example Business',
            'site_tagline' => 'We build things',
            'locale' => 'en',
            'timezone' => 'Asia/Kathmandu',
            'contact_email' => 'hello@example.test',
            'contact_phone' => '+977-1-5555555',
            'contact_address' => 'Kathmandu',
            'social_links' => ['facebook' => 'https://facebook.com/example'],
            'analytics_settings' => [
                'google_analytics_id' => 'G-ABC123',
                'google_tag_manager_id' => 'GTM-ABC123',
            ],
            'robots_index' => true,
            'robots_follow' => false,
            'is_active' => true,
        ]);

        $update->assertOk();
        $update->assertJsonPath('data.site_name', 'Example Business');
        $update->assertJsonPath('data.robots_follow', false);
        $update->assertJsonPath('data.social_links.facebook', 'https://facebook.com/example');

        $this->assertSame(1, DB::connection('company')->table('website_settings')->count());

        $reread = $this->authCompany()->getJson('/api/company/website/settings');

        $reread->assertOk();
        $reread->assertJsonPath('data.site_name', 'Example Business');
    }

    public function test_settings_reject_unsafe_urls_and_unallowlisted_analytics_keys(): void
    {
        $this->authCompany()->putJson('/api/company/website/settings', [
            'social_links' => ['facebook' => 'javascript:alert(1)'],
        ])->assertStatus(422)->assertJsonValidationErrors('social_links.facebook');

        $this->authCompany()->putJson('/api/company/website/settings', [
            'social_links' => ['facebook' => 'http://facebook.com/example'],
        ])->assertStatus(422)->assertJsonValidationErrors('social_links.facebook');

        $this->authCompany()->putJson('/api/company/website/settings', [
            'analytics_settings' => ['evil_secret' => 'x'],
        ])->assertStatus(422)->assertJsonValidationErrors('analytics_settings');
    }

    public function test_settings_require_the_view_and_edit_permissions(): void
    {
        [$viewerToken, $viewer] = $this->createUserWithoutWebsitePermissions();

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->withToken($viewerToken)
            ->getJson('/api/company/website/settings')
            ->assertForbidden();

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->withToken($viewerToken)
            ->putJson('/api/company/website/settings', ['site_name' => 'Nope'])
            ->assertForbidden();

        $this->assertSame(0, DB::connection('company')->table('website_settings')->count());
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function createUserWithoutWebsitePermissions(): array
    {
        return $this->withinTenant(function (): array {
            $user = User::factory()->create([
                'name' => 'Website Viewer',
                'username' => 'website-viewer',
                'email' => 'website-viewer@example.test',
                'is_active' => true,
            ]);

            $user->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->accountantRole->id,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$token->accessToken, $user];
        });
    }
}
