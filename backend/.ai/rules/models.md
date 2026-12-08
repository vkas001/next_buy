---
paths:
  - app/Models/Tenant.php
---

# Models

## Tenant name lives in data JSON column
The tenants table has no `name` column. Tenant name is stored inside the `data` JSON column (cast as array). When creating/updating a tenant, pass `'data' => ['name' => $value]` instead of `'name' => $value`. The `name` key is not mass-assignable via $fillable — use the data array explicitly.
