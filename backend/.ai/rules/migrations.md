---
paths:
  - 'database/migrations/**'
  - 'packages/modules/*/database/migrations/central/**'
  - 'packages/modules/*/database/migrations/tenant/**'
---

# Migrations

## Pre-deployment: edit the create migration, never add an alter migration
This project is **not deployed**. There is no migration history to preserve, so
**never** create `add_*` / alter migrations for tables we own �?" fold the new
column/index into the original `create_*_table` migration (and its `down()`).

An additive migration is only legitimate for a **vendor-owned** table we cannot
edit (e.g. Passport `oauth_access_tokens`, Spatie permission pivots). Everything
else lives in the create statement so the schema reads as one source of truth.
