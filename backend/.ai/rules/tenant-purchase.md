---
paths:
  - 'app/Models/Tenant/Purchase/**'
---

# Tenant Purchase

## Bind tenant-tier Account relations explicitly on CompanyScoped purchase models
Purchase models are CompanyScoped (per-company DB) but their supplier/cash `Account` relations point at the tenant-tier `accounts` table. Eloquent's newRelatedInstance() only skips inheriting the parent connection when the related model returns a non-null getConnectionName(); Account (TenantScoped) returns null, so a plain belongsTo(Account::class) eager-loads `accounts` against the company DB and throws "Base table or view not found: accounts". Define these relations explicitly: `$related = (new Account)->setConnection(config('database.default')); return new BelongsTo($related->newQuery(), $this, 'supplier_account_id', 'id', 'supplier');`. Already applied to PurchaseOrder, SupplierPayment, PurchaseReturn.
