<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use App\Models\InstalledAppModule;
use Tests\TenantTestCase;

/**
 * Public website API: unauthenticated host resolution to a company, public
 * context/settings envelopes, and neutral 404s for unknown hosts.
 */
class PublicWebsiteApiTest extends TenantTestCase
{
    use InteractsWithWebsiteCompany;

    private const HOST = 'shop.example.test';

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

    public function test_context_resolves_the_company_from_the_host_without_authentication(): void
    {
        $response = $this->getJson('http://'.self::HOST.'/api/public/website/context');

        $response->assertOk();
        $response->assertJsonPath('data.realm', 'company');
        $response->assertJsonPath('data.company.id', $this->company->id);
        $response->assertJsonPath('data.company.name', 'Test Company');
        $response->assertJsonPath('data.website.active', true);
        $response->assertJsonPath('data.website.locale', 'en');
        $response->assertJsonPath('data.website.timezone', 'Asia/Kathmandu');

        // Never a tenant directory: no tenant identifiers on the payload.
        $payload = $response->json('data');
        $this->assertArrayNotHasKey('tenant_id', $payload);
        $this->assertArrayNotHasKey('tenant', $payload);
    }

    public function test_settings_are_public_and_expose_no_internal_fields(): void
    {
        $response = $this->getJson('http://'.self::HOST.'/api/public/website/settings');

        $response->assertOk();
        $response->assertJsonPath('data.site_name', 'Public Site');
        $response->assertJsonPath('data.social_links.facebook', 'https://facebook.com/example');

        $data = $response->json('data');

        $this->assertArrayNotHasKey('id', $data);
        $this->assertArrayNotHasKey('created_at', $data);
        $this->assertArrayNotHasKey('updated_at', $data);
        $this->assertArrayNotHasKey('analytics_settings', $data);
    }

    public function test_unknown_host_returns_a_neutral_404(): void
    {
        $response = $this->getJson('http://unknown.example.test/api/public/website/context');

        $response->assertStatus(404);
        $response->assertJsonPath('error', 'not_found');
        $response->assertJsonPath('message', 'Not found.');

        $this->assertNull($response->json('data'));
    }

    public function test_404_when_the_module_is_not_enabled_for_the_company(): void
    {
        InstalledAppModule::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('app_module_id', $this->websiteModule->id)
            ->update(['status' => 'disabled']);

        $this->getJson('http://'.self::HOST.'/api/public/website/settings')
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');
    }
}
