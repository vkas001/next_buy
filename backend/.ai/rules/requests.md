---
paths:
  - 'app/Http/Requests/**'
---

# Requests

## Route params in FormRequests are strings, not models
Chain access like `$this->route('branch')->id` is a PHP 8 "Attempt to read property 'id' on string" bug — route params resolve to the bare id string unless the route uses an explicit model binding (e.g. `{branch:...}`). Use `$branchId = $this->route('branch');` directly (Rule::unique(..., $id) and `unique:table,col,$id` both accept string ids). Same crash pattern existed in UpdateBranchRequest and UpdateCompanyRequest; tests: BranchCreateTest (mysql group), CompanyUpdateTest (TenantTestCase).
