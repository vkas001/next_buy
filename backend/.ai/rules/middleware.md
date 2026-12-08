---
paths:
  - app/Http/Middleware/ResolveTenantBusinessContext.php
---

# Middleware

## A request BODY `company_id` is the company-scope selector, not payload data
`ResolveTenantBusinessContext` resolves the active company as `input('company_id') ?: header('X-Company-ID')` — body input WINS over the header. So a stray `company_id` in any JSON body silently becomes the company scope and returns 422 "Invalid company scope." when the caller holds no `company_assignments` row for it. Never put `company_id` in a payload (cart lines, sale/payment bodies) and never write it on CompanyScoped models — the company is implied by the connection. Guarded by the assignment + RBAC check, so it is not an escalation vector, just a footgun. See PosTerminalAdminTest::test_body_company_id_is_a_scope_selector_not_payload_data.
