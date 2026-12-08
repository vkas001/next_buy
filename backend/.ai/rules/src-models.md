---
paths:
  - 'packages/modules/accounting/src/Models/**'
---

# Src Models

## Pin tenant-shared models to the tenant connection
`Account` (and other tenant-shared accounting models) must override `getConnectionName()` to return `tenancy()->initialized ? 'tenant' : null` (mirroring User). Eloquent's `newRelatedInstance()` makes a relation inherit the parent model's connection, so eager loading `CompanyAccount::with('account')` from a company-connection row would otherwise query the non-existent `accounts` table in the company DB. Same applies to any relation from a CompanyScoped model to a TenantScoped model.
