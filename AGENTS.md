# iBIZ v2 — Workspace Guide

Monorepo for the iBIZ OS rewrite. Three sub-projects plus a design-doc library:

```
v2/
  ibiz_backend_v2/    Laravel 13 API kernel (multi-tenant, Passport, Spatie RBAC, Scramble)
  ibiz_frontend_v2/   React 19 + Vite + Tailwind v4 desktop-OS shell (iBIZ OS)
  ibiz_docs_v2/       design/plan docs (source of truth), organized into topic folders
```

Each sub-project has its own `AGENTS.md` with its local commands and conventions.
**When working inside a sub-project, read its `AGENTS.md` first and follow it.**
This root file covers cross-cutting structure and rules.

---

## Code search — use the MCP FIRST

The workspace is indexed in the **codebase-memory MCP**. Before reaching for `grep`/`glob`/manual file reads, search the knowledge graph:

- **`codebase-memory_search_graph`** (project: `D-Jobs-Aansh-Tech-Infinity-BIZ-v2-ibiz_backend_v2` or `...-ibiz_frontend_v2`) — natural-language + semantic search over functions, classes, routes, variables. Use this to *find* code by intent.
- **`codebase-memory_get_code_snippet`** — read a specific function/class by its qualified name (look it up via `search_graph` first).
- **`codebase-memory_trace_path`** — trace callers/callees, data flow, cross-service HTTP calls.
- **`codebase-memory_get_architecture`** — architecture overview, hotspots, clusters, layers.
- **`codebase-memory_query_graph`** — complex Cypher queries (e.g. hot-path/loop analysis).

Rules:
- **Prefer MCP search over `grep`/`glob`** for locating code, understanding call graphs, and impact analysis.
- The backend index is fresh (rebuild after significant changes if the graph feels stale). Re-index with `codebase-memory_index_repository` on the sub-project path when you've made many changes.
- Fall back to `grep`/`glob`/`read` only when you need raw text spanning many files, or when the MCP lacks something (e.g. exact string matches across config/seeders).

---

## Layout & entry points

| Area | Entry point |
|---|---|
| Backend | `ibiz_backend_v2/AGENTS.md` — Laravel/PHP conventions, artisan, Pint, PHPUnit |
| Frontend | `ibiz_frontend_v2/AGENTS.md` — React/Vite/SCSS folder-per-component, mock layer |
| Docs | `ibiz_docs_v2/<topic>/v2-*.md` — design docs; **check the relevant doc before coding a feature**. Topics: `overview/`, `auth/`, `platform/`, `subscription/`, `domain/`, `verticals/`, `frontend/`, `process/`, `plans/`, `audits/` |

## Commands

- Backend: `cd ibiz_backend_v2` then `php artisan ...`, `vendor\bin\pint.bat <file> --format agent`, `php artisan test --compact`
- Frontend: `cd ibiz_frontend_v2` then `npm run dev`, `npm run build`, `npm run lint` (type-only)
- From the repo root, `composer fresh` delegates to `ibiz_backend_v2` (`@composer --working-dir=ibiz_backend_v2 fresh`) — no need to cd into the backend.

## Browser testing — Python Playwright (standard)

- **Always use the Python Playwright harness** in `ibiz_frontend_v2/e2e_py/` (`py e2e_py/domain_login_e2e.py`, `py e2e_py/central_company_domains_smoke.py`) for E2E flows against the Herd-served `dist` on the `*.ibiz2.test` domains. Never drive Playwright step-by-step via MCP browser tools.
- Prereqs: Python 3 (`py` launcher), `pip install playwright`, `playwright install chromium`. Rebuild the frontend (`npm run build`) and clean-seed the backend before running.
- Details and script-writing conventions in `ibiz_frontend_v2/AGENTS.md`.

## Three-tier tenancy (implemented)

The backend now isolates data across **three database tiers**:

| Tier | DB name | Holds | Models |
|---|---|---|---|
| Central | `ibiz_api_v2` | tenant registry, packages, central admins, oauth, OS settings | `CentralUser`, `Tenant`, `Package`, `AuditLog`, `OsPersonalizationSetting` |
| Tenant | `ibiz_<tenant_id>` | tenant users, shared currency settings | `User`, `CurrencySetting` |
| Company | `ibiz_<tenant_id>_c<company_id>` | operational data — accounts, items, stock, sales, purchase, vouchers, tax, terminals | all `App\Models\Tenant\*` (via `CompanyScoped`) |

Key pieces:
- `app/Traits/CompanyScoped.php` — connection switcher for operational models; also provides the legacy `withoutTenantScopeForce()` stub and a no-op `tenant_filter` scope so old call sites keep working.
- `app/Traits/TenantScoped.php` — still used by `User` / `CurrencySetting` (tenant tier), and by `Account` / `AccountGroup` (shared across all companies in the tenant DB). Use `TenantScoped` for data shared globally across companies; use `CompanyScoped` for per-company operational data.
- `app/Services/Tenancy/CompanyDatabaseManager.php` — create / migrate / seed company DBs (`provision()`).
- `app/Services/Tenancy/CompanyContextResolver.php` — activate/clear the active company context.
- `app/Http/Middleware/ResolveTenantBusinessContext.php` — resolves company/branch/FY context and activates the company connection.
- Company DBs run the full tenant migration set (`00_foundation` → `21_triggers`) so they are self-contained and operational FKs to `companies`/`currencies`/`users`/`roles` resolve in-DB.
- The tenant DB runs ONLY `00_foundation` + `01_company` (`config/tenancy.php` `migration_parameters.path`) — shared tables (companies, users, branches, currencies, roles/permissions, fiscal years, settings). Operational tables (items, prices, stock, sales, purchase, vouchers, …) exist only in company DBs.

**Rule:** company-tier data goes through `CompanyScoped` models. Don't reintroduce `company_id` WHERE filtering on operational models — isolation is by database now. When provisioning a company, use `CompanyDatabaseManager::provision($companyId, $tenantId, $name)`.

## API docs (Scramble)

- `/docs/api.json` — combined spec (all tiers)
- `/docs/central.json` — central-tier routes only (filtered by tenancy middleware)
- `/docs/tenant.json` — tenant-tier routes only (excludes the company tier)
- `/docs/company.json` — company-tier routes only (tenant tier minus CompanyScoped controllers)
- Regenerate with `php artisan scramble:export` (writes `api.json`).
- Tag splitting is configured in `ibiz_backend_v2/app/Providers/AppServiceProvider.php`.

## Documentation workflow

Docs stay in sync with the code by following a fixed cycle. Use the matching skill at each stage:

| Stage | When | Skill | Output |
|---|---|---|---|
| **1. Design doc** | Before coding a feature | `doc-coauthoring` | a `v2-*.md` design/plan doc in the matching `ibiz_docs_v2/<topic>/` folder |
| **2. Code** | Implement against the design doc | per-project AGENTS.md | the feature in backend/frontend |
| **3. Conventions** | As code lands | `infer-conventions` | durable rules recorded via Boost `record-rule` → `.ai/rules` |
| **4. Architecture snapshot** | Periodically (every few months) | `document-project` | `architecture.md` / `standards.md` / `patterns.md` per sub-project |
| **5. Implementation reference** | **Whenever auth, tenancy, RBAC, company-DB, query, or route behavior changes** | `v2-implementation-reference.html` | update `ibiz_docs_v2/v2-implementation-reference.html` (interactive) to reflect the code as built |

Rules:
- **Design docs before code** is the default flow (`ibiz_docs_v2/v2-*.md` is the source of truth).
- `doc-coauthoring` is language-agnostic — use it for web, React Native, and Electron docs alike.
- `infer-conventions` is **backend-only** (Laravel/PHP); do not use it for frontend stacks.
- `document-project` has excellent support for TypeScript (React/React Native/Electron) and only basic support for PHP — run it per sub-project and treat output as a draft to merge with the hand-written design docs.
- **`v2-implementation-reference.html` is auto-maintained:** whenever code changes in any of these areas, update that doc in the same change — auth/session flows, token lifetimes, `user_sessions`, three-tier DB/company provisioning, `CompanyScoped`/`TenantScoped`, RBAC names/controllers/grants, `QueryResolver` params, Scramble tiered specs, or central/tenant routing. It documents reality; keep it truthful. (The interactive HTML is the canonical reference; an `.md` snapshot may be kept in sync alongside it.)
- **Rebuild the HTML reference after editing design docs:** `v2-implementation-reference.html` is a **self-contained** file with all `v2-*.md` docs embedded (works offline via `file://` — no server). After creating/editing any `v2-*.md`, regenerate it with `php ibiz_docs_v2/build-reference.php`. The generator reads the template at `ibiz_docs_v2/_templates/v2-implementation-reference.tpl.html` plus all `v2-*.md` (recursively, keyed by folder), and inlines them into `window.PLANS`. Never hand-edit the generated `.html`; edit the `.tpl.html` template or the `.md` docs, then rebuild. Don't open `_templates/*.tpl.html` as a doc — it has no embedded content.
- Docs are not code: update `ibiz_docs_v2` when the user asks, or as part of this workflow when a feature ships.

## Cross-project rules

- **Design docs before code:** behavior decisions live in `ibiz_docs_v2` (e.g. `v2-rbac-design.md`, `v2-sales-design.md`). Read the relevant one before implementing.
- **No secrets:** never commit `.env`, keys, or tokens.
- **Docs are not code:** update `ibiz_docs_v2` only when the user explicitly asks — code changes alone don't require doc edits.
- **Respect per-project conventions:** backend follows its own AGENTS.md (Pint, PHPUnit, artisan make:*); frontend follows its own (folder-per-component, mock layer, `npm run lint`).
- **Form validation is mirrored, not duplicated:** frontend forms use zod + react-hook-form (see `ibiz_frontend_v2/AGENTS.md` Rule 14), and every zod schema in `ibiz_frontend_v2/src/lib/validation/schemas/` mirrors the Laravel FormRequest/Validator rules for the same entity. When a backend validation rule changes, the matching zod schema changes in the same change — never one without the other.
- **Pre-deployment: never add alter migrations.** The project is **not deployed**, so there is no schema history to preserve. Never create `add_*`/alter migrations for tables we own — fold the new column/index into the original `create_*_table` migration (and its `down()`). An additive migration is legitimate only for a **vendor-owned** table we cannot edit (e.g. Passport `oauth_access_tokens`, Spatie permission pivots). See `ibiz_backend_v2/.ai/rules/migrations.md`.
