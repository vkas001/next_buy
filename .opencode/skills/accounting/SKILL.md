---
name: accounting
description: "Always invoke when the task touches the accounting domain: chart of accounts, account groups, accounts, vouchers, voucher types, journal entries, double-entry bookkeeping, ledger balances, opening balances, fiscal years, account/branch/company scoping, or financial postings that originate from sales, purchase, or tax flows. Also invoke when the user mentions debit/credit, DrCr, T-Accounts, trial balance, or accounting periods. Build every accounting feature on the double-entry rule: each posting must balance (total debit equals total credit) and must run inside a database transaction with an immutable journal. Do not use for general CRUD, inventory-only logic with no ledger effect, or authentication."
license: MIT
metadata:
  author: laravel
---

# Accounting

Guidelines for building backend accounting features in this Laravel API. This app is a multi-tenant business suite ("Infinity BIZ"). The accounting module covers account groups, accounts, voucher types, vouchers, journal details, and account balances scoped by `company`, `branch`, and `fiscal_year`.

## Core Domain (mirrors the frontend model)

- **AccountGroup**: tree of chart-of-accounts groups. Fields: `name`, `alias`, `code`, `group_nature` (`asset | liability | equity | income | expense`), `normal_balance_type` (`debit | credit`), `parent_id`, `path`, `formatted_path`, `depth`, `level`, `indented_name`, `display_order`, `is_global`, `is_system`, `is_default`, plus `company_id`/`branch_id` scoping (null = global/system).
- **Account**: a ledger account. Belongs to an `AccountGroup`. Carries contact fields (address, phone, TIN, email) and `default_balance_type`. Linked to companies via `CompanyAccount` (a pivot with per-company `code`/`alias`) and to banks via polymorphic `BankAccount`.
- **VoucherType**: the document template for entries. Has `affects_inventory: yes|no`, `affects_accounting: yes|no`, `nature`, a default account, and numbering config (`numbering_method`, `prefix`, `suffix`, `reset_period`).
- **Voucher**: the journal header. `voucher_no`, `manual_no`, `reference`, `date`/`voucher_date_en`/`voucher_date_np`, `total_debit`, `total_credit`, `total_amount`, `source_type` + `source_id` (the originating document, e.g. a sales invoice), `is_locked`, `status`, `posted_at`, `cancelled_at`, `cancellation_reason`, `created_by`, `approved_by`, `narration`.
- **VoucherDetail**: one leg of a journal entry. `line_no`, `account_id`, `type` (`Dr`/`Cr`), `amount`, plus optional `cost_center_id`, `branch_id`, `fiscal_year_id`, `tax_category_id`, `item_id`, `party_id`, `tds_entry_id`, `bill_sundry_line_id`, `narration`.

## Double-Entry Bookkeeping

Every voucher is a set of `VoucherDetail` legs that must always balance:

- **Total debit equals total credit.** A voucher that does not balance is rejected with a 422 and no rows are persisted.
- **Money is stored as an integer in the currency's minor unit** (NPR → paisa, `1 NPR = 100 paisa`; USD → cents) — never float, never decimal (ledger design §1.4). Summation and comparison use exact integer arithmetic (`bcadd()`/`bccomp()`, or plain `int` math on minor units). Tax/exchange *rates* stay decimal — they are ratios multiplied against minor-unit integers and rounded at post time. Never use `==` or `+` on floats.
- A voucher whose `affects_accounting = 'no'` does not create `VoucherDetail` rows; it only stores `Voucher` metadata.

## Every Posting Is Atomic

- Wrap voucher creation (`Voucher` + all `VoucherDetail` rows) in a single DB transaction. On any failure, roll back the whole entry; partial journals are never allowed.
- Take row locks (`lockForUpdate()`) around counters, voucher-number sequences, and opening-balance reads under concurrency so two requests cannot mint the same number or double-post.
- Posting/approval transitions (`is_locked`, `posted_at`, `approved_by`) happen inside the transaction: a locked voucher may not be edited, and a posted voucher may only be reversed (reversing voucher or a documented cancel flow that sets `cancelled_at` + `cancellation_reason`), never a bare state flip without an audit trail.

## Scoping & Ledger Integrity

- Every money touch is scoped to `company_id` (mandatory) and honors `branch_id` and `fiscal_year_id` where used. Filter ledger reads and postings by the caller's tenant context; never leak balances across companies.
- Opening balances live on `AccountBalance` keyed by `company_account`, `branch`, `fiscal_year`, with `opening_balance` + `opening_balance_type` and `previous_year_balance`. Post opening balances as balanced opening vouchers inside the fiscal year rather than mutating `AccountBalance` directly, keeping the journal complete.
- The general ledger is derived from `VoucherDetail` rows (Dr/Cr per account summed into balances); it is not a separately writable table. Balance artifacts such as `AccountBalance` are projections regenerated from the journal, so no code may write an account's running balance without a matching voucher.

## Voucher Types & Source Documents

- Sales, purchases, receipts, payments, journal, and contra all flow through `VoucherType` + `Voucher` + `VoucherDetail` even when they also touch inventory/tax. The `affects_inventory`/`affects_accounting` flags decide side effects; tax or TDS on a leg uses `tax_category_id`/`tds_entry_id` on the detail.
- `source_type`/`source_id` link a voucher to its originating document (sales, purchase, POS). Validate that the source exists and that each source posts at most one accounting voucher.
- Keep `voucher_date_en` (Gregorian) and `voucher_date_np` (Bikram Sambat) consistent with the fiscal-year boundary used by `AccountBalance`.

## Validation Rules

- Use Laravel Form Requests. A voucher create/update request must validate: balanced totals (totals recomputed server-side, never trusted from the client), at least two legs, positive `amount` per leg, an `account_id` that exists, and that the target fiscal year is not closed.
- Server recomputes `total_debit`, `total_credit`, `total_amount`; reject when a submitted total disagrees beyond the minor-unit tolerance (2 paisa, ledger design §1.4).
- Referential `fiscal_year_id`: a voucher cannot post into a closed fiscal year — validate `is_closed` before insert.
- Idempotency: accept an `idempotency_key` on voucher-creation endpoints and return the already-created voucher on retry, preventing double postings.

## Structure & Style

- Use the double-entry journal as the single source of truth for accounting features; vouchers posted for a document form the connected ledger.
- Put posting logic in a dedicated service or action class (per the project's existing convention), used by controllers and any jobs that post. Never put accounting logic inline in a route closure.
- Define Eloquent models with explicit relations: `accountGroup()`, `account()`, `voucherType()`, `branch()`, `fiscalYear()`, `voucherDetails()`; cast money columns to `integer` minor units (paisa/cents).
- Expose amounts through Eloquent API Resource classes converting minor units to the currency precision for display, keeping the stored integer unchanged.
- Run `vendor/bin/pint` when PHP files change and add feature tests covering: balanced entry accepted, unbalanced entry rejected, closed-year rejection, one voucher per source, idempotency, and cancelling a posted voucher.

## Pitfalls

- Saving an unbalanced voucher "draft" into the DB.
- Using float math on money (`0.1 + 0.2 !== 0.3`); store minor-unit integers and do integer arithmetic.
- Reading a balance in one query and writing a dependent value later outside a locked transaction.
- Ignoring tenant (company) scoping between different companies.
- Editing a ledger running-balance directly instead of deriving it from vouchers.
- Shipping a confirm/cancel flow that flips a flag while bypassing the audit path.