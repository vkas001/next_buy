<?php

namespace App\Providers;

use DateInterval;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Set token expiration times (using DateInterval)
        Passport::tokensExpireIn(new DateInterval('PT24H')); // 24 hours
        Passport::refreshTokensExpireIn(new DateInterval('P30D')); // 30 days
        Passport::personalAccessTokensExpireIn(new DateInterval('PT24H')); // 24 hours

        // Register Passport routes with universal middleware for multi-tenancy
        // This makes Passport routes accessible to both central and tenant apps
        Passport::ignoreRoutes();

        Route::group([
            'as' => 'passport.',
            'middleware' => [
                'web',
                'universal', // Allow access from both central and tenant domains
                InitializeTenancyByDomain::class, // Initialize tenancy by domain
            ],
            'prefix' => config('passport.path', 'oauth'),
            'namespace' => '\Laravel\Passport\Http\Controllers',
        ], function () {
            $this->loadRoutesFrom(base_path('vendor/laravel/passport/routes/web.php'));
        });
    }
}
