---
paths:
  - 'tests/**'
---

# Tests

## Prefer parallel test execution wherever possible
Run tests in parallel whenever the suite supports it — `php artisan test --parallel` (Laravel gives each process its own DB) — for whole-suite and multi-file runs, to cut wall time. Prefer it by default over running files one after another.

Caveat for tenant/company suites: `Tests\TenantTestCase` and the module company-DB harnesses create **fixed** sqlite files (`database/ibiz_test`, `database/ibiz_test_c<id>`), which are **not parallel-safe** — two processes collide with `Tenant cannot be created. Reason: Database ibiz_test already exists` because the second process's `@unlink` fails while the first still holds the file (this is a harness limitation, not a code bug). So:
- Use `php artisan test --parallel` for suites that are parallel-safe.
- For tenant/company feature tests, either run them **serialized**, or give each parallel stream/agent its **own tenant test DB** (a dedicated `ibiz_<stream>test` name in that stream's harness) so no two processes share a file.
- Never assume the shared `database/ibiz_test` is free when another agent/stream may be running tests in the same worktree — that is the cause of most spurious "database already exists" failures in parallel runs.

## Use TenantTestCase for tenant-routed API tests
Tenant-routed feature tests must extend Tests\TenantTestCase (not plain TestCase). It creates a real sqlite tenant DB (database/ibiz_<id>), runs `migrate` with config('tenancy.migration_parameters') against the swapped default connection, and pins Passport to the central DB via PASSPORT_CONNECTION=sqlite in phpunit.xml. Never use `tenants:migrate-fresh` inside RefreshDatabase tests — it drops/VACUUMs the central :memory: DB and corrupts the open transaction. Delete the tenant sqlite file (tearDown already does) since it is outside RefreshDatabase's transaction.

## SQLite suites skip MySQL tamper triggers — test trigger SQL in the mysql group
Company-tier feature tests build a sqlite company DB and explicitly exclude the MySQL-only tamper-trigger migrations, so the sqlite suites CANNOT catch trigger bugs (this is how `trg_sales_documents_prevent_update` blanket-blocked `posted` -> `cancelled` and broke `POST /sales-documents/{id}/cancel` while SalesPostingApiTest stayed green). Any change to a `create_*_tamper_triggers` migration needs a `@group mysql` test against a real MySQL company DB — see SalesTamperTriggerMySqlTest.

Also: `php artisan test --group=mysql` finds NOTHING, because phpunit.xml has a root `<groups><exclude><group>mysql</group></exclude></groups>` and the config exclusion beats the CLI flag (the docblocks in the mysql-group tests promise a command that does not work). Run them with a config that drops that block, e.g. copy phpunit.xml to a temp file, strip `<groups>...</groups>`, then `vendor/bin/phpunit --configuration phpunit.mysql-tmp.xml --group mysql`.
