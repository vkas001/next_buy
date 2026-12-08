---
paths:
  - 'ibiz_frontend_v2/e2e_py/**'
---

# E2E Py

## Python Playwright is the only E2E harness
All Playwright E2E/browser testing uses the Python Playwright harness in ibiz_frontend_v2/e2e_py/ (py e2e_py/domain_login_e2e.py, py e2e_py/central_company_domains_smoke.py) against the Herd-served dist on the *.ibiz2.test domains. Never use step-by-step MCP browser tools. Scripts: sync API, headed by default, ASCII-only prints (Windows console is cp1252), PASS/FAIL report per step, screenshot on failure. Backend must be clean-seeded (php artisan seed:test-environment --force) and the frontend built (npm run build) before running.
