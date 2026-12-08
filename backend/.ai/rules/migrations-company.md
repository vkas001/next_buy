---
paths:
  - 'packages/modules/*/database/migrations/company/**'
---

# Migrations Company

## Pre-deployment: edit the create migration, never add an alter migration
This project is **not deployed**. There is no migration history to preserve, so
**never** create `add_*` / alter migrations for your own tables �?" fold the new
column/index into the original `create_*_table` migration (and its `down()`).
An additive migration is only legitimate for a **vendor-owned** table we cannot
edit (Passport `oauth_access_tokens`, Spatie permission pivots). This keeps the
schema readable as the create statements and avoids migration sprawl.

## Tamper triggers live in their owning module's company migrations
Tamper-protection triggers are owned by the module that owns the table, not by core. Core `database/migrations/tenant/21_triggers/2026_07_13_000001_*` keeps ONLY `tamper_log` + `audit_logs` + IRD (`cbms_logs`, `ird_bills`). Owners: vouchers/voucher_details/account_balances/tds_entries → accounting; sales_documents/sales_document_items/sales_payments → sales; bill_sundries → billing; stock_transactions → inventory; purchase_bills/purchase_bill_items/supplier_payments/supplier_payment_allocations → purchase. Each module migration is named `2026_07_13_00000X_create_<module>_tamper_triggers.php`, guards `in_array(driver, ['mysql','mariadb'], true)` (MariaDB reports `mariadb`, not `mysql`), and `down()` drops exactly the names it creates. Laravel's migrator sorts migration files globally by filename across all `--path` dirs, so a module migration timestamped after its tables still runs after them. `tds_entries` is created by core `13_nepal`, but its trigger sits in the accounting module — keep that ordering in mind.
