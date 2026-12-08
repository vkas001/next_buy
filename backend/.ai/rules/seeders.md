---
paths:
  - database/seeders/AppModuleSeeder.php
---

# Seeders

## A new app_modules row also needs installed_app_modules rows per tenant
The company/tenant StartMenu is manifest-driven: `GET api/.../app-modules/manifest?with_installed=1` returns an app only when that exact `app_modules.id` has an enabled `installed_app_modules` row for the tenant (AppModuleController::manifest ~line 264). Creating the row in `AppModuleSeeder` (or via `module:install <key>`, which only seeds the module-key row) is NOT enough — the window row will be invisible. `AppModuleSeeder` now backfills this itself: after upserting the manifest it calls `TenantProvisioningService::installSystemModulesForTenant($tenantId)` for every existing tenant, so a standalone `php artisan db:seed --class=AppModuleSeeder` is the backfill path (idempotent; it installs every active `is_system` row, plus all active rows when `modules.dev_install_all` is on). Provisioning does this for new tenants; `composer fresh` re-seeds everything. Non-system (optional/paid) rows stay with `module:install` / the module store. The frontend re-fetches the manifest on load and overwrites its `ibiz.os.apps.<realm>` localStorage cache, so a reload suffices after seeding.
