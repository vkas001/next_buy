---
paths:
  - 'app/Http/Controllers/Tenant/Company/**'
---

# Company

## Branch duplicate names return a friendly 422, never raw SQLSTATE
Store/UpdateBranchRequest guard name with Rule::unique(Branch::class, 'name') (model-based → runs on the active company DB; ignore($branchId) on update) and override name.unique to 'A branch with this name already exists.'. BranchController's store/update additionally catch UniqueConstraintViolationException → same 422 shape, so a validation-passed-but-collided insert never leaks $e->getMessage() (SQLSTATE) to clients.
