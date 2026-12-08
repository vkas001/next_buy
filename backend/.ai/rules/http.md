---
paths:
  - 'app/Http/**/*.php'
---

# Http

## Bind company roles per-request, never persist via syncRoles
Never call syncRoles() (or otherwise persist roles) on the authenticated user inside request middleware/controllers to bind the active company's role. Bind transiently with $user->setRelation('roles', collect([$role])) + PermissionRegistrar::forgetCachedPermissions(). Persisted Spatie roles are admin-managed state; the per-company effective role lives in company_assignments and must be resolved per request. Regression coverage: tests/Feature/CompanyRoleBindingTest.php.
