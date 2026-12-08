---
paths:
  - 'packages/modules/purchase/**'
---

# Purchase

## Purchase module owns HTTP/services; models and migrations stay core
Purchase is the installable module `ibiz/purchase-module` (packages/modules/purchase): ServiceProvider + payloads/module.yaml + payloads/permissions.yaml + routes/api.php (prefix `api/company/purchase`, module.enabled:purchase) + src/Http/{Controllers,Requests,Resources} + src/Services. The Eloquent models (App\Models\Tenant\Purchase\*) and migrations (database/migrations/tenant/09_purchase) intentionally stay in core and are already aligned to the DB. Purchase tables are per-company (CompanyScoped); there is NO company_id column — DB isolation, not WHERE filtering. Bills/payments/returns post via App\Services\Accounting\VoucherPostingService (thin vouchers table). Money is integer minor units; quantities decimal(15,3). Do not add config toggles — one mode per step (PO submit status-only, GRN confirm stock-only, bill post voucher-only for GRN-linked bills).

## Purchase module is fully self-contained (models, migrations, seeders included)
`ibiz/purchase-module` owns everything: src/Models (Ibiz\Modules\Purchase\Models), src/Http/{Controllers,Requests,Resources}, src/Services, src/Exceptions, routes/api.php (prefix api/company/purchase, module.enabled:purchase), database/migrations/company (11 table migrations + create_purchase_tamper_triggers), database/seeders (PurchaseType/PurchaseOrder/PurchaseOrderItem/GoodReceiptNote/GoodReceiptItem), payloads/{module.yaml,permissions.yaml}. NOTHING purchase-related lives in app/ or database/ anymore. The purchase tables' tamper triggers moved out of core 21_triggers into the module and are MySQL-guarded. Purchase company migrations run after core folds because CompanyDatabaseManager appends module paths — keep module deps (accounting/inventory/masters) ahead of purchase in composer order. GRN permission is `good_receipt_note:*` (not `good_receipt`). Bills/payments/returns post via App\Services\Accounting\VoucherPostingService. DocumentNumberService is currently bypassed (document_number_sequences has no company_id) with a per-FY fallback number.
