---
paths:
  - 'app/Services/**'
---

# Services

## No cross-connection relation existence checks — query both tiers separately
Never use `has()`, `whereHas()`, `whereDoesntHave()`, `withCount()` or `Relation::noConstraints()` on a relation that spans DB tiers (e.g. Account -> companyAccounts/partyProfiles). Laravel renders the nested subquery against the PARENT model's connection, so a company-tier table is looked for in the tenant DB and fails with "table company_accounts doesn't exist". Eager loading and direct property access work; only the existence/count predicates break. Resolve both sides explicitly: query the company tier for the related ids, then filter the parent query by `whereNotIn`/an id array (see `accountIdsAlreadyLinkedToParties()` in CompanyAccountingBootstrapService and SalesDocumentDefaults).
