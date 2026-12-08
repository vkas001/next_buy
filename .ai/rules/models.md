---
paths:
  - app/Models/Tenant.php
---

# Models

## Tenant name is a required column
The tenants table has a required `name` string column. Use `$request->name` directly in `Tenant::create()` and `$tenant->update()`. The `data` JSON column is for optional metadata only.
