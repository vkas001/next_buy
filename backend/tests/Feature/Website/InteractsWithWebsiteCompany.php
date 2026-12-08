<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use App\Models\AppModule;
use App\Models\CentralCompanyDomain;
use App\Models\Company;
use App\Models\InstalledAppModule;
use App\Models\User;
use Closure;
use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Models\WebsiteTag;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the website module + a real sqlite company database for the
 * company-tier website tests (mirrors the tax/parties harnesses).
 *
 * The company database uses only the sqlite-compatible subset the website
 * tables need: foundation, 01_company reference tables and the website module
 * company migrations.
 */
trait InteractsWithWebsiteCompany
{
    protected AppModule $websiteModule;

    /**
     * Register + install the website module for the test tenant so both the
     * module.enabled:website gate and the public availability check pass.
     */
    protected function installWebsiteModule(): void
    {
        $this->websiteModule = AppModule::create([
            'key' => 'website',
            'module_key' => 'website',
            'display_name' => 'Website',
            'component_name' => 'WebsiteAdmin',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['website_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->websiteModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    /**
     * Create + migrate the sqlite company database for the given company.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        $paths = [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/website/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Bind a public host to the test tenant + company in the CENTRAL
     * company_domains table (the source of truth for host resolution).
     */
    protected function registerCompanyDomain(string $domain, ?Company $company = null): CentralCompanyDomain
    {
        return CentralCompanyDomain::create([
            'tenant_id' => $this->tenant->id,
            'company_id' => ($company ?? $this->company)->id,
            'domain' => $domain,
        ]);
    }

    /**
     * Create a second company, provision its company database and return it —
     * used by the cross-company isolation tests.
     */
    protected function provisionSecondCompany(string $name = 'Second Company'): Company
    {
        $company = $this->withinTenant(fn (): Company => Company::create([
            'name' => $name,
            'date_type' => 'AD',
        ]));

        $this->provisionCompanyDatabase((int) $company->id);

        return $company;
    }

    /**
     * Run a callback with an active company context (company connection +
     * config('tenant.company_id')) so CompanyScoped models read/write the
     * right company database outside an HTTP request.
     *
     * The company connection is (re)pointed at the sqlite file this trait
     * provisioned directly — the resolver's own connection rebuild derives a
     * differently-named database and would otherwise leave the connection
     * unconfigured after clear().
     */
    protected function onCompany(int $companyId, Closure $callback): mixed
    {
        return $this->withinTenant(function () use ($companyId, $callback): mixed {
            $this->configureCompanyConnection($companyId);

            config(['tenant.company_id' => $companyId]);

            try {
                return $callback();
            } finally {
                config(['tenant.company_id' => null]);
            }
        });
    }

    /**
     * Register the company connection against the sqlite file this trait
     * migrated (mirrors provisionCompanyDatabase(), kept separate so it can be
     * re-applied after any code that unsets the connection).
     */
    protected function configureCompanyConnection(int $companyId): void
    {
        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => database_path('ibiz_test_c'.$companyId),
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createCategory(int $companyId, array $attributes = []): WebsiteCategory
    {
        return $this->onCompany($companyId, fn (): WebsiteCategory => WebsiteCategory::create(array_merge([
            'content_type' => WebsiteCategory::TYPE_BLOG,
            'name' => 'Category',
            'slug' => 'category-'.Str::lower(Str::random(6)),
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createTag(int $companyId, array $attributes = []): WebsiteTag
    {
        return $this->onCompany($companyId, fn (): WebsiteTag => WebsiteTag::create(array_merge([
            'name' => 'Tag',
            'slug' => 'tag-'.Str::lower(Str::random(6)),
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createPost(int $companyId, array $attributes = []): WebsitePost
    {
        return $this->onCompany($companyId, fn (): WebsitePost => WebsitePost::create(array_merge([
            'slug' => 'post-'.Str::lower(Str::random(6)),
            'title' => 'Post',
            'status' => ContentStatus::Draft,
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createProject(int $companyId, array $attributes = []): WebsiteProject
    {
        return $this->onCompany($companyId, fn (): WebsiteProject => WebsiteProject::create(array_merge([
            'slug' => 'project-'.Str::lower(Str::random(6)),
            'title' => 'Project',
            'status' => ContentStatus::Draft,
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createTestimonial(int $companyId, array $attributes = []): WebsiteTestimonial
    {
        return $this->onCompany($companyId, fn (): WebsiteTestimonial => WebsiteTestimonial::create(array_merge([
            'name' => 'Jane Doe',
            'quote' => 'Great work.',
            'status' => ContentStatus::Draft,
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createWebsiteSetting(array $attributes = []): void
    {
        $payload = array_merge([
            'site_name' => 'Public Site',
            'site_tagline' => 'Tagline',
            'locale' => 'en',
            'timezone' => 'Asia/Kathmandu',
            'contact_email' => 'hello@example.test',
            'contact_phone' => '+977-1-5555555',
            'contact_address' => 'Kathmandu',
            'social_links' => json_encode(['facebook' => 'https://facebook.com/example']),
            'analytics_settings' => json_encode(['google_analytics_id' => 'G-ABC123']),
            'robots_index' => true,
            'robots_follow' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes);

        DB::connection('company')->table('website_settings')->insert($payload);
    }

    protected function authCompany(): static
    {
        // A prior public (host-resolved) request or withCompanyToken() call can
        // leave tenant.company_id / the company connection / the resolved
        // Passport user in a state the next request would inherit. Reset all
        // three so the request always authenticates as the management user
        // against the primary company.
        config(['tenant.company_id' => null]);
        $this->configureCompanyConnection((int) $this->company->id);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app['auth']->guard('api')->forgetUser();

        $this->flushHeaders();

        return $this
            ->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($this->authToken)
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * Create a management user assigned to the test company with the given
     * role and return [plainToken, user].
     *
     * @return array{0: string, 1: User}
     */
    protected function createUserWithRole(Role $role, string $username): array
    {
        return $this->withinTenant(function () use ($role, $username): array {
            $user = User::factory()->create([
                'name' => $username,
                'username' => $username,
                'email' => $username.'@example.test',
                'is_active' => true,
            ]);

            $user->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $role->id,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$token->accessToken, $user];
        });
    }

    /**
     * Request builder for a custom token + company scope.
     */
    protected function withCompanyToken(string $token, ?Company $company = null): static
    {
        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) ($company ?? $this->company)->id)
            ->withToken($token);
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
