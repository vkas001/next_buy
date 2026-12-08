<?php

namespace App\Providers;

use App\Guards\TieredTokenGuard;
use App\Http\Controllers\CompanyAuthController;
use App\Http\Controllers\Tenant\BranchAssignmentController;
use App\Http\Controllers\Tenant\Company\BranchController;
use App\Http\Controllers\Tenant\Company\CompanyUserController;
use App\Http\Controllers\Tenant\Company\FiscalYearController;
use App\Http\Controllers\Tenant\Company\TaxSettingController;
use App\Models\User;
use App\Observers\AuditableObserver;
use App\Services\Tenancy\CompanyDatabaseManager;
use Dedoc\Scramble\Configuration\ApiPath;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;
use Ibiz\Modules\Masters\Http\Controllers\CurrencySettingController;
use Ibiz\Modules\Masters\Http\Controllers\DocumentNumberSequenceController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\PassportUserProvider;
use League\OAuth2\Server\ResourceServer;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Validate required package CDN config — a missing CDN URL is a
        // misconfiguration that must surface immediately, not a subtle
        // runtime bug (v2-plan-env-package-cdn).
        if (empty(config('packages.cdn_url'))) {
            abort(500, 'PACKAGES_CDN_URL is not set in .env — the module CDN URL is required.');
        }

        Model::preventLazyLoading(! $this->app->isProduction());

        $this->configureRateLimiting();
        $this->configureScrambleApis();

        // Tier-aware Passport guard: employee tokens (company_id claim) must
        // resolve the company-DB user, never a same-numeric-id tenant user
        // (employee-auth design D3).
        $this->registerTieredTokenGuard();

        // Passport keys and OAuth tables should use central storage
        // This is configured in config/passport.php with PASSPORT_CONNECTION
        $observer = AuditableObserver::class;

        User::observe($observer);
        Role::observe($observer);
        Permission::observe($observer);
    }

    protected function registerTieredTokenGuard(): void
    {
        // Register under the stock `passport` driver name so
        // HasApiTokens::getProviderName() (which only recognises
        // driver === 'passport') still resolves the provider for every user
        // model. This overrides Passport's own registration — behaviour is
        // identical for management/central tokens, and employee tokens get
        // the tier-aware CompanyUser resolution.
        Auth::extend('passport', function ($app, $name, array $config) {
            $provider = new PassportUserProvider(
                Auth::createUserProvider($config['provider']),
                $config['provider']
            );

            return new TieredTokenGuard(
                $app->make(ResourceServer::class),
                $provider,
                $app->make(ClientRepository::class),
                $app->make(Encrypter::class),
                $app->make(Request::class),
                $app->make(CompanyDatabaseManager::class),
            );
        });
    }

    protected function configureScrambleApis(): void
    {
        $modules = [
            'AuthController' => 'Auth',
            'TenantController' => 'Tenants',
            'CentralTenantOverviewController' => 'Tenants',
            'CentralUserController' => 'Users & Access',
            'CentralRoleController' => 'Roles & Permissions',
            'PackageController' => 'Packages',
            'PackageFeatureController' => 'Packages',
            'AuditLogController' => 'Audit',
            'OsPersonalizationController' => 'OS Settings',
            'CurrencyController' => 'Currencies',
            'TaxSettingController' => 'Tax',
            'CompanyAuthController' => 'Auth',
            'BranchController' => 'Branches',
            'CompanyUserController' => 'Users & Access',
            'CurrencySettingController' => 'Currency',
            'DocumentNumberSequenceController' => 'Documents',
            'DocumentTemplateController' => 'Documents',
            'FiscalYearController' => 'Fiscal Years',
            'BranchAssignmentController' => 'Branch Assignments',
            'TwoFactorController' => 'Auth',
            'CompanyAccessController' => 'Companies',
            'CompanyController' => 'Companies',
            'PermissionRegistryController' => 'Roles & Permissions',
            'ManagementUserController' => 'Users & Access',
            'GroupReportController' => 'Reports',
            'CentralCompanyDomainController' => 'Companies',
            'CentralUserAssignmentController' => 'Users & Access',
            'BootstrapContextController' => 'System',
        ];

        Scramble::resolveTagsUsing(function (RouteInfo $routeInfo, Operation $operation) use ($modules) {
            $className = (string) $routeInfo->className();
            $module = $modules[class_basename($className)] ?? 'General';

            $scope = $this->routeScope($routeInfo->route);
            $path = $this->routePath($routeInfo->route);

            // Tenant "current profile / package" self-info endpoints.
            if ($scope === 'Tenant' && in_array($path, ['tenant/profile', 'tenant/package'], true)) {
                $module = 'Profile';
            }

            return ["{$scope}/{$module}"];
        });

        $this->registerTieredApis();
    }

    /**
     * Register separate Scramble API definitions per tenancy tier. Central and
     * tenant are split by the `initialize.tenancy.by.header` middleware; the
     * company tier is a subset of the tenant tier (company-DB controllers), so
     * new routes added to the correct group are picked up automatically without
     * hardcoding a route list.
     */
    protected function registerTieredApis(): void
    {
        // Central: routes WITHOUT the tenancy-initialization middleware.
        Scramble::registerApi('central', [
            'ui' => ['title' => 'iBIZ Central API'],
        ])
            ->routes(fn (Route $route) => $this->isApiRoute($route) && ! $this->routeUsesTenancy($route))
            ->expose(document: fn ($router, $action) => $router->get('docs/central.json', $action)->name('scramble.docs.central'));

        // Company: tenant-initialized routes whose controller operates on
        // company-DB (CompanyScoped) data.
        Scramble::registerApi('company', [
            'ui' => ['title' => 'iBIZ Company API'],
        ])
            ->routes(fn (Route $route) => $this->isApiRoute($route) && $this->routeUsesTenancy($route) && $this->routeIsCompanyTier($route))
            ->expose(document: fn ($router, $action) => $router->get('docs/company.json', $action)->name('scramble.docs.company'));

        // Tenant: routes WITH the tenancy-initialization middleware, excluding
        // the company tier (which is documented separately).
        Scramble::registerApi('tenant', [
            'ui' => ['title' => 'iBIZ Tenant API'],
        ])
            ->routes(fn (Route $route) => $this->isApiRoute($route) && $this->routeUsesTenancy($route) && ! $this->routeIsCompanyTier($route))
            ->expose(document: fn ($router, $action) => $router->get('docs/tenant.json', $action)->name('scramble.docs.tenant'));
    }

    /**
     * Whether the route belongs to the documented API surface, matching the
     * combined spec's `api_path` filter (config/scramble.php).
     */
    protected function isApiRoute(Route $route): bool
    {
        return ApiPath::from(config('scramble.api_path', 'api'))->matches((string) $route->uri());
    }

    protected function routeUsesTenancy(Route $route): bool
    {
        foreach ($route->middleware() as $middleware) {
            $name = is_string($middleware) ? $middleware : '';
            if (str_contains($name, 'initialize.tenancy.by.header') || str_contains($name, 'InitializeTenancyByHeader')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the route operates on company-DB (CompanyScoped) data.
     *
     * Detection uses two strategies:
     *  1. URI prefix: routes under `api/company/` (module-registered routes)
     *     are always company tier — the prefix is the canonical signal.
     *  2. Controller whitelist: for non-module routes that live outside the
     *     `api/company/` prefix but still hit the company DB (e.g.
     *     BranchController under `api/tenant/branches`).
     */
    protected function routeIsCompanyTier(Route $route): bool
    {
        $uri = (string) $route->uri();

        // All module-registered routes use the api/company/{key} prefix.
        if (str_starts_with($uri, 'api/company/')) {
            return true;
        }

        // Non-module routes that operate on company-DB data.
        $actionName = $route->getActionName();

        if (! str_contains($actionName, '@')) {
            return false;
        }

        $controller = explode('@', $actionName)[0];

        return in_array($controller, [
            CompanyAuthController::class,
            BranchAssignmentController::class,
            BranchController::class,
            CompanyUserController::class,
            CurrencySettingController::class,
            DocumentNumberSequenceController::class,
            FiscalYearController::class,
            TaxSettingController::class,
        ], true);
    }

    protected function routeScope(Route $route): string
    {
        if ($this->routeUsesTenancy($route) && $this->routeIsCompanyTier($route)) {
            return 'Company';
        }

        return $this->routeUsesTenancy($route) ? 'Tenant' : 'Central';
    }

    protected function routePath(Route $route): string
    {
        $uri = (string) $route->uri();

        return str_starts_with($uri, 'api/') ? substr($uri, 4) : $uri;
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(100)->by($request->user()->id)
                : Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            $identifier = (string) ($request->input('email') ?: $request->input('username') ?: '');

            return [
                // Per-credential cap: brute-forcing one account is slow.
                Limit::perMinute(5)->by($identifier.'|'.$request->ip()),
                // Per-IP cap: rotating identifiers from one host stays capped.
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('tenant-api', function (Request $request) {
            if ($request->is('api/external/*')) {
                $token = (string) $request->bearerToken();

                return Limit::perMinute(200)->by('external:'.sha1($token ?: $request->ip()));
            }

            return $request->user()
                ? Limit::perMinute(200)->by($request->user()->id)
                : Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('central-admin', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(150)->by($request->user()->id)
                : Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('os-personalization', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(60)->by($request->user()->id)
                : Limit::perMinute(60)->by($request->ip());
        });

        // Auth-exempt payment gateway callback endpoints — gateways call back
        // with status updates so rate limiting is per-IP and generous.
        RateLimiter::for('payment-callback', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        // Report render/export (R25): expensive (PDF via headless browser), so
        // a tight per-user ceiling; falls back to IP for unauthenticated hits.
        RateLimiter::for('report-render', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip());
        });
    }
}
