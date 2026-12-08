<?php

use App\Http\Controllers\AppModuleController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Central\CentralCompanyDomainController;
use App\Http\Controllers\Central\CentralTenantDomainController;
use App\Http\Controllers\Central\CentralUserAssignmentController;
use App\Http\Controllers\Central\CompanyCategoryController;
use App\Http\Controllers\Central\CompanyTypeController;
use App\Http\Controllers\Central\PurchaseTransactionController;
use App\Http\Controllers\Central\SubscriptionController;
use App\Http\Controllers\CentralRoleController;
use App\Http\Controllers\CentralTenantOverviewController;
use App\Http\Controllers\CentralUserController;
use App\Http\Controllers\ModuleCategoryController;
use App\Http\Controllers\OsPersonalizationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PackageFeatureController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Protected routes for central domain
Route::middleware(['auth:api', 'ensure.token.tenant.matches', 'throttle:central-admin'])->group(function () {
    // Auth routes
    Route::prefix('auth')->middleware('ensure.session.current')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/verify-password', [AuthController::class, 'verifyPassword']);
        Route::get('/sessions', [AuthController::class, 'sessions']);
        Route::post('/sessions/{sessionId}/revoke', [AuthController::class, 'revokeSession']);
        Route::post('/2fa/enable', [TwoFactorController::class, 'sendCode']);
        Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm']);
        Route::post('/2fa/disable', [TwoFactorController::class, 'disable']);
    });

    // Tenant management routes
    Route::prefix('central/tenants')->group(function () {
        Route::get('/', [TenantController::class, 'index']);
        Route::post('/', [TenantController::class, 'store']);

        // Tenant overview (must precede {id} so it is not captured as a tenant id)
        Route::get('/overview', [CentralTenantOverviewController::class, 'index']);

        Route::get('/{id}', [TenantController::class, 'show']);
        Route::put('/{id}', [TenantController::class, 'update']);
        Route::delete('/{id}', [TenantController::class, 'destroy']);

        // Tenant specific actions
        Route::post('/{id}/change-package', [TenantController::class, 'changePackage']);
        Route::post('/{id}/extend-expiration', [TenantController::class, 'extendExpiration']);
        Route::patch('/{id}/data', [TenantController::class, 'updateData']);
        Route::post('/{id}/impersonate', [TenantController::class, 'impersonate']);
        Route::post('/{id}/provision', [TenantController::class, 'provision']);
        Route::post('/{id}/provision-tenant-db', [TenantController::class, 'provisionTenantDb']);

        // Tenant user management
        Route::get('/{tenant}/users', [TenantController::class, 'users']);
        Route::post('/{tenant}/users', [TenantController::class, 'createUser']);
        Route::post('/{tenant}/users/{user}/reset-password', [TenantController::class, 'resetPassword']);
        Route::post('/{tenant}/users/{user}/force-password-change', [TenantController::class, 'forcePasswordChange']);
        Route::patch('/{tenant}/users/{user}/status', [TenantController::class, 'updateUserStatus']);

        // Management-user company assignments (managed from the central UI;
        // explicit int params — no implicit binding before tenancy initializes)
        Route::get('/{tenant}/management-users', [CentralUserAssignmentController::class, 'managementUsers']);
        Route::get('/{tenant}/management-options', [CentralUserAssignmentController::class, 'options']);
        Route::post('/{tenant}/users/{userId}/assignments', [CentralUserAssignmentController::class, 'assign']);
        Route::put('/{tenant}/users/{userId}/assignments/{companyId}', [CentralUserAssignmentController::class, 'update']);
        Route::delete('/{tenant}/users/{userId}/assignments/{companyId}', [CentralUserAssignmentController::class, 'revoke']);

        // Setup summary (read-only)
        Route::get('/{tenant}/setup-summary', [TenantController::class, 'setupSummary']);

        // Company management (central admin)
        Route::post('/{tenant}/companies', [TenantController::class, 'centralAddCompany']);

        // Health diagnostics
        Route::get('/{tenant}/health', [TenantController::class, 'health']);

        // Domain management
        Route::post('/{tenant}/domains', [CentralTenantDomainController::class, 'add']);
        Route::put('/{tenant}/domains/{domain}', [CentralTenantDomainController::class, 'update']);
        Route::delete('/{tenant}/domains/{domain}', [CentralTenantDomainController::class, 'remove']);

        // Company-domain binding (central admin)
        Route::prefix('{tenant}/companies/{company}/domains')->group(function () {
            Route::get('/', [CentralCompanyDomainController::class, 'index']);
            Route::post('/', [CentralCompanyDomainController::class, 'store']);
            Route::put('/{companyDomain}', [CentralCompanyDomainController::class, 'update'])
                ->whereNumber('companyDomain');
            Route::delete('/{companyDomain}', [CentralCompanyDomainController::class, 'destroy'])
                ->whereNumber('companyDomain');
        });

        // Enhanced status management (with reason)
        Route::post('/{tenant}/status', [TenantController::class, 'updateStatus']);
    });

    Route::get('/central/audit-logs', [AuditLogController::class, 'index']);
    Route::get('/central/audit-logs/{auditLog}', [AuditLogController::class, 'show']);

    // Central user management
    Route::prefix('central/users')->middleware('permission:central_users:view')->group(function () {
        Route::get('/', [CentralUserController::class, 'index']);
        Route::get('/{user}', [CentralUserController::class, 'show']);
    });

    Route::prefix('central/users')->middleware('permission:central_users:manage')->group(function () {
        Route::post('/', [CentralUserController::class, 'store']);
        Route::put('/{user}', [CentralUserController::class, 'update']);
        Route::delete('/{user}', [CentralUserController::class, 'destroy']);
        Route::post('/{user}/status', [CentralUserController::class, 'toggleStatus']);
        Route::post('/{user}/reset-password', [CentralUserController::class, 'resetPassword']);
    });

    Route::post('/central/users/{user}/roles', [CentralUserController::class, 'assignRoles'])->middleware('permission:central_users:assign_roles');
    Route::post('/central/users/{user}/permissions', [CentralUserController::class, 'syncPermissions'])->middleware('permission:central_users:assign_permissions');

    // Central role management
    Route::get('/central/permissions', [CentralRoleController::class, 'permissions'])->middleware('permission:permissions:view');
    Route::get('/central/roles/registry', [CentralRoleController::class, 'registry'])->middleware('permission:permissions:view');

    Route::prefix('central/roles')->middleware('permission:central_roles:view')->group(function () {
        Route::get('/', [CentralRoleController::class, 'index']);
        Route::get('/{role}', [CentralRoleController::class, 'show']);
    });

    Route::prefix('central/roles')->middleware('permission:central_roles:manage')->group(function () {
        Route::post('/', [CentralRoleController::class, 'store']);
        Route::put('/{role}', [CentralRoleController::class, 'update']);
        Route::delete('/{role}', [CentralRoleController::class, 'destroy']);
    });

    Route::post('/central/roles/{role}/permissions', [CentralRoleController::class, 'syncPermissions'])->middleware('permission:central_roles:assign_permissions');

    Route::prefix('central/os')->group(function () {
        Route::get('personalization', [OsPersonalizationController::class, 'show']);
        Route::put('personalization', [OsPersonalizationController::class, 'update']);
        Route::delete('personalization/reset', [OsPersonalizationController::class, 'reset']);
    });

    // Central package management (write ops; public read lives under /packages)
    Route::prefix('central/packages')->group(function () {
        Route::get('/', [PackageController::class, 'index'])->middleware('permission:packages:view');
        Route::get('/{package}', [PackageController::class, 'show'])->middleware('permission:packages:view');
        Route::post('/', [PackageController::class, 'store'])->middleware('permission:packages:manage');
        Route::put('/{package}', [PackageController::class, 'update'])->middleware('permission:packages:manage');
        Route::delete('/{package}', [PackageController::class, 'destroy'])->middleware('permission:packages:manage');
    });

    // Central subscriptions — derived from tenant package state
    Route::prefix('central/subscriptions')->group(function () {
        Route::get('/', [SubscriptionController::class, 'index'])
            ->middleware('permission:subscriptions:view');
    });

    // Central purchase transactions — derived from module purchases
    Route::prefix('central/purchase-transactions')->group(function () {
        Route::get('/', [PurchaseTransactionController::class, 'index'])
            ->middleware('permission:purchase_transactions:view');
    });

    // Central canonical company types + module bundle
    Route::prefix('central/company-types')->middleware('permission:company_types:view')->group(function () {
        Route::get('/', [CompanyTypeController::class, 'index']);
        Route::get('/{key}/bundle', [CompanyTypeController::class, 'bundle']);
    });
    Route::prefix('central/company-types')->middleware('permission:company_types:manage')->group(function () {
        Route::post('/', [CompanyTypeController::class, 'store']);
        Route::put('/{key}', [CompanyTypeController::class, 'update']);
        Route::delete('/{key}', [CompanyTypeController::class, 'destroy']);
        Route::post('/{key}/bundle/bump', [CompanyTypeController::class, 'bump']);
        Route::post('/{key}/apply', [CompanyTypeController::class, 'apply']);
    });

    // Central package feature registry
    Route::prefix('central/package-features')->group(function () {
        Route::get('/', [PackageFeatureController::class, 'index'])->middleware('permission:packages:view');
        Route::get('/{packageFeature}', [PackageFeatureController::class, 'show'])->middleware('permission:packages:view');
        Route::post('/', [PackageFeatureController::class, 'store'])->middleware('permission:packages:manage');
        Route::put('/{packageFeature}', [PackageFeatureController::class, 'update'])->middleware('permission:packages:manage');
        Route::delete('/{packageFeature}', [PackageFeatureController::class, 'destroy'])->middleware('permission:packages:manage');
        Route::post('/{packageFeature}/attach', [PackageFeatureController::class, 'attachToPackage'])->middleware('permission:packages:manage');
        Route::post('/{packageFeature}/detach', [PackageFeatureController::class, 'detachFromPackage'])->middleware('permission:packages:manage');
    });

    // Central app module registry (system + installable app metadata)
    Route::prefix('central/app-modules')->group(function () {
        Route::get('/', [AppModuleController::class, 'index']);
        Route::post('/', [AppModuleController::class, 'store']);
        Route::get('/{appModule}', [AppModuleController::class, 'show']);
        Route::put('/{appModule}', [AppModuleController::class, 'update']);
        Route::delete('/{appModule}', [AppModuleController::class, 'destroy']);

        // Install / uninstall lifecycle (Phase 5) — central admin only.
        Route::post('/{appModule}/install', [AppModuleController::class, 'install']);
        Route::post('/{appModule}/uninstall', [AppModuleController::class, 'uninstall']);
    });

    // Central per-company module activation (Phase 5)
    Route::prefix('central/tenants/{tenantId}/companies/{companyId}/modules')->group(function () {
        Route::get('/', [AppModuleController::class, 'companyStatus']);
        Route::post('/{appModule}/toggle', [AppModuleController::class, 'toggleCompany']);
    });

    // Central company-categories admin (Phase 2.9 admin page)
    Route::prefix('central/tenants/{tenantId}/company-categories')->group(function () {
        Route::get('/', [CompanyCategoryController::class, 'index']);
        Route::post('/', [CompanyCategoryController::class, 'store']);
        Route::put('/{key}', [CompanyCategoryController::class, 'update']);
        Route::delete('/{key}', [CompanyCategoryController::class, 'destroy']);
    });

    // Module ↔ category assignment sync (used by the same admin page)
    Route::get('/central/app-modules/{appModule}/categories', [ModuleCategoryController::class, 'index']);
    Route::put('/central/app-modules/{appModule}/categories', [ModuleCategoryController::class, 'sync']);
});
