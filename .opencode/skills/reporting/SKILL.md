---
name: reporting
description: "Always invoke when the task touches reports and reporting: trial balance, general ledger, P&L, balance sheet, day book, cash book, AR/AP aging, VAT summary, stock register, report tree/section resolution, N+1-free SQL aggregation, report caching/invalidation, or report rendering (PDF/HTML). Also invoke for currency/multi-currency reporting or number-to-words. Canonical sources: docs/v2-reporting-design.md + ledger §8 report tree. Money is integer minor units; render converts to currency decimals."
license: MIT
metadata:
  author: iBizz v2
---

# Reporting

Build reports on `docs/v2-reporting-design.md` and ledger §8. All money is integer minor units stored in the ledger, reports, IRD, CBMS; render converts to currency decimals at display (money skill).

## Architecture

- One `ReportDataProvider` per report: `data(array $filters)`, `defaultFilters()`, `schema()`, `title()`, `permission()`; registered in a `ReportDefinitionRegistry` (the single source for the list endpoint, reports center, and render controller). Reports are online-only.
- Permission per report: `reports:view` + per-report key (e.g. `reports:trial-balance`).

## N+1-free aggregation (mandatory)

- Aggregate with SQL `SUM`/`GROUP BY`; **never** load rows then loop (v1's report + invoice-render N+1 bugs). Query-count tests required. Every query carries `company_id` + optional `branch_id` + `fiscal_year_id` (R5) — no ancestor unfiltered queries.

## Report tree / section resolution

- Account groups map to **report sections** via the group `report_section` field + the **effective-chart scope** (`company_id IS NULL OR = :company`), fixing the v1 `where(company_id, null)` default-to-Asset bug. Applies to P&L (income/expense) and balance sheet (asset/liability/equity).

## No double-count balances

- `opening_balance` is the FY-start figure only; mid-FY = opening + post-opening lines (never opening + all lines). Period-balance fast path via `stock_period_balances`/`account_balances` where available.

## Status guards are real

- Reports filter `status='posted'` **unconditionally**; no schema-has-column tricks that silently include drafts (R10).

## Returns / netting

- VAT summary net of returns; purchase book net of debit notes; sales book net of credit notes.

## Catalog (ledger §8)

- Trial balance: account balances grouped by section; **DR=CR must balance**. GL: `journal_entry_lines` per account, opening + post-opening. Day book: posted journal entries by date range. Cash book: bank/cash account lines incl. receipts/payments. P&L: income/expense over period. Balance sheet: asset/liability/equity sections; retained earnings from P&L.

## Endpoints & caching

- `GET /api/v2/reports` (registry), `GET /api/v2/reports/{key}` (data, permission-gated), `.../render?output=pdf|html` via DocumentRenderService with a low limiter (e.g. 5-10/min per user) + per-company concurrency guard.
- Cache keys (R35): `report:{company_id}:{fiscal_year_id}:{report_key}:{params_hash}`. Invalidate on posting/cancel/return in the same transaction as the post — never TTL-only, never stale fiscal data. Reports read posted immutable data only; a report never re-runs posting logic.