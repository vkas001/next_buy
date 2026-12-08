---
paths:
  - app/Http/Controllers/Tenant/CompanyAccessController.php
---

# Tenant

## Management users enter companies via a company-DB mirror token
A management user entering a company authenticates as a token-only `CompanyUser` mirror (`users.management_user_id` = tenant user id) in that company DB, and gets a company-scoped Passport token (`management_company:tenant:{t}:company:{c}:actor:{uid}`) minted by `activate` via `ManagementCompanyMirrorService`. Company routes then evaluate company-DB RBAC. Role mapping is by NAME (both tiers seed identical role names); a missing role is created with no permissions, never Super Admin. Mirrors are never password-loginable. Do NOT reintroduce transient `syncRoles` persistence on the tenant user for company permissions — the mirror token is the intended path; the per-request `setRelation('roles', …)` binding is only the legacy header fallback.
