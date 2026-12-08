<?php

use App\Http\Middleware\CheckTenantPackage;
use App\Http\Middleware\EnsureGroupReportsOwner;
use App\Http\Middleware\EnsureImpersonationTenantMatches;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureNotEmployee;
use App\Http\Middleware\EnsureSessionCurrent;
use App\Http\Middleware\EnsureTokenTenantMatches;
use App\Http\Middleware\InitializeTenancyByHeader;
use App\Http\Middleware\InitializeTenancyForBroadcast;
use App\Http\Middleware\ResetPermissionCache;
use App\Http\Middleware\ResolveTenantBusinessContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->priority([
            InitializeTenancyByHeader::class, // Must be first
            EncryptCookies::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthenticatesRequests::class, // Passport/Auth runs here
            SubstituteBindings::class,
        ]);
        $middleware->alias([
            'check.package' => CheckTenantPackage::class,
            'initialize.tenancy.by.header' => InitializeTenancyByHeader::class,
            'initialize.tenancy.broadcast' => InitializeTenancyForBroadcast::class,
            'resolve.tenant.scope' => ResolveTenantBusinessContext::class,
            'ensure.session.current' => EnsureSessionCurrent::class,
            'ensure.token.tenant.matches' => EnsureTokenTenantMatches::class,
            'reject.employee' => EnsureNotEmployee::class,
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'impersonation.tenant.match' => EnsureImpersonationTenantMatches::class,
            'group.reports.owner' => EnsureGroupReportsOwner::class,
            'module.enabled' => EnsureModuleEnabled::class,
        ]);

        // Enable CORS for API routes, then reset the (global) Spatie permission
        // cache so each context rebuilds it from its own database.
        $middleware->api(prepend: [
            HandleCors::class,
            ResetPermissionCache::class,
        ]);

        // This app has no web login route: unauthenticated guests must fall
        // through to AuthenticationException (rendered as 401 JSON for api/*
        // via shouldRenderJsonWhen below), never to a route('login')
        // redirect — which threw RouteNotFoundException and masked auth
        // failures as HTTP 500.
        $middleware->redirectGuestsTo(fn (): ?string => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return null;
        });
    })->create();
