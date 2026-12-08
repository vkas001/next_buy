---
name: v2-workspace
description: Use when working across the iBIZ v2 monorepo — when a task spans the Laravel backend, React frontend, or design docs, when touching multi-tenancy (central/tenant/company DB tiers), CompanyScoped models, Scramble API docs, or when deciding which sub-project a change belongs in. Triggers on terms like "v2", "iBIZ", "tenancy", "company DB", "CompanyScoped", "ibiz_backend_v2", "ibiz_frontend_v2", "ibiz_docs_v2", "three-tier".
---

# iBIZ v2 Monorepo

Three sub-projects under `v2/`. Each has its own `AGENTS.md` — **always read the relevant one before working inside it** and follow it.

```
v2/
  ibiz_backend_v2/    Laravel 13 API kernel (Passport, Spatie RBAC, Scramble)
  ibiz_frontend_v2/   React 19 + Vite + Tailwind v4 desktop-OS shell
  ibiz_docs_v2/       38 design docs (v2-*.md) — source of truth for behavior
```

## Routing a task to the right sub-project

- **API/DB/RBAC/auth/permissions/tenancy** → `ibiz_backend_v2`
- **UI/desktop shell/windows/mock data** → `ibiz_frontend_v2`
- **Behavior questions, "how should X work?"** → read `ibiz_docs_v2` first, then implement
- **Spans both** → read both AGENTS.md files, do backend then frontend, keep contracts aligned

## Three-tier tenancy (the load-bearing model)

Data is isolated by **database**, not by WHERE filters:

| Tier | DB | Models |
|---|---|---|
| Central | `ibiz_api_v2` | `CentralUser`, `Tenant`, `Package`, `AuditLog`, `OsPersonalizationSetting` |
| Tenant | `ibiz_<tenant_id>` | `User`, `CurrencySetting` |
| Company | `ibiz_<tenant_id>_c<company_id>` | all `App\Models\Tenant\*` via `CompanyScoped` |

Hard rules:
- **Operational models use `CompanyScoped`.** Do NOT add `company_id` WHERE filtering — isolation is by DB.
- **Shared models** (`User`, `CurrencySetting`) keep `TenantScoped`.
- `CompanyScoped` provides `getConnectionName()` (→ `company` when `config('tenant.company_id')` set + tenancy initialized) plus the legacy `withoutTenantScopeForce()` stub and a no-op `tenant_filter` scope for old call sites.
- **Provisioning a company DB:** use `App\Services\Tenancy\CompanyDatabaseManager::provision($companyId, $tenantId, $name)` (create + migrate + seed, idempotent).
- Company DBs run the **full** tenant migration set (`00_foundation` → `21_triggers`) so FKs to reference tables resolve in-DB.
- Activate company context in request flows via `CompanyContextResolver::resolve($companyId)` (done in `ResolveTenantBusinessContext` middleware).

## Common backend commands

- `php artisan route:list` — inspect routes
- `php artisan scramble:export` — regenerate `api.json`; tiered specs at `/docs/central.json` and `/docs/tenant.json`
- `vendor\bin\pint.bat <file> --format agent` — format PHP before finishing
- `php artisan test --compact` — run tests
- `composer dump-autoload` — after adding/removing classes

## Cross-cutting rules

- Read the relevant `ibiz_docs_v2/v2-*.md` before implementing behavior.
- Never commit `.env`, keys, or tokens.
- Don't update docs unless explicitly asked.
- When a change could touch both tiers (e.g. a model's connection), verify against the tier table above before editing.
