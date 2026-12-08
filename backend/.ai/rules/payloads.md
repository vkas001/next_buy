---
paths:
  - 'packages/modules/*/payloads/module.yaml'
---

# Payloads

## app_modules is single-source: windows in module.yaml, never the seeder
Module launcher windows belong in packages/modules/<key>/payloads/module.yaml under `apps:` (registered by App\Services\Modules\ModuleRegistrar, tagged managed_by=module:<key>). The module's own app_modules row is HEADLESS (component_name NULL) — it is feature-gating metadata, never a window. Shell/system windows live only in AppModuleSeeder::SYSTEM_APPS (managed_by=seeder). Never add a module-owned window to the seeder (that was the duplicate-component / central-crash bug class). After changing manifests or the seeder, run `php artisan manifest:drift` (or the ManifestDriftTest) — it fails when the DB registry drifts from the manifests+seeder.
