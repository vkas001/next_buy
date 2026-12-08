---
name: document-billing
description: "Always invoke when the task touches sales/POS documents, purchase orders/bills, GRN, bill sundries (freight, round_off, discounts, TDS-as-sundry), discounts/rules, document numbering/DNS sequences, state machine of quotes->orders->challan->invoice, returns/debit notes/credit notes, or server-authoritative total computation. Canonical sources: docs/v2-sales-design.md, v2-purchase-design.md, v2-bill-sundry-design.md, v2-discount-design.md, v2-document-design.md. Do not use for pure ledger/journal work (see accounting skill) or inventory-only flows."
license: MIT
metadata:
  author: iBizz v2
---

# Document Billing (Sales / Purchase / Sundries / Discounts / DNS)

Build sales, purchase, bill-sundry, discount, and numbering features with these load-bearing rules.

## R-pillars

- **R3** single server-side posting pipeline (one server post for every client; no divergent external flows).
- **R4** row-locked, idempotent posts (`lockForUpdate`, `Idempotency-Key`); no double-post.
- **R5** schema-level `company_id` + `branch_id` + `fiscal_year_id` on every operational & sequential row; discount structures carry required `company_id` + `branch_id`.
- **R10** one mode per step — no config toggles that flip behavior.
- **R58/R59/R60** integer minor-unit money, tolerance table only (money skill / ledger §1.4).

## Status authority

- `document_status` is the **single authoritative** status read by reports/IRD/reconciliation. `posting_status` / `stored_document_status` / `effective_status` are derived — never filters.
- `SalesDocumentItem.status` only `pending | delivered | cancelled`: `pending` on draft → `delivered` on post; `cancelled` **only** via document-level reversal. Partial returns set `quantity_returned` and leave the line `delivered` — never a standalone line cancel.
- Posted documents are **immutable**: no hard-delete, no PATCH after post. Cancellation = reversal journal + stock restore. Returns create posted credit/debit notes.

## Server-authoritative computation (D6)

Client payloads are inputs. **Server recomputes and rejects client-supplied**: totals (`subtotal/tax/discount/bill_sundry/round_off/total`), per-line tax/amounts, sundry amounts, discount amounts (client sends scheme id only), `tender_amount`/`change_due`, and the `is_stock_reserved/is_stock_deducted/is_accounting_posted` flags. Client-assigned `document_number` and identity/creator ids are rejected.

## Bill sundries (bill-sundry design)

- `bill_sundry_types` (template) → snapshot onto `bill_sundries` (attached morph lines, **no separate sundry-lines table**). Snapshot `rate/amount/calc_type/apply_on/nature` at attach; never re-derive from the live type (no recalc).
- Roles (`tax | freight | round_off | discount | withholding | other_addition | other_deduction | unknown`) impose a **canonical evaluation order**: `discount → tax → freight → other → round_off`. `round_off` is last, deduction, `affects_tax_summary=false`, and can **never** run before discount.
- Behavior flags (`isDefault, applyOnSales, applyOnPurchase, autoApply, allowManualEdit, isMandatory`) snapshotted at attach. Validate: reject `applyOnSales=false` on a sales doc; reject removing an `isMandatory` sundry; reject client override when `allowManualEdit=false`.
- **Each sundry posts to its own account** (fixes v1 collapsed-sundry bug).

## Rounding-off × money policy

- Money is integer minor units (paisa); rates are decimal with the product rounded at post to `CompanyCurrencySetting.decimal_places/rounding_method`. `round_off` forces the total to the currency precision so the posted total is exact at minor-unit precision. Rendered total == posted total (hard requirement).

## Discounts (discount design)

- `discount_structures` (type `fixed|percentage`, `discount_on item|bill|net`, branch-scoped) + `discount_rules` (quantity tiers; min inclusive / max exclusive; overlapping brackets rejected).
- Applied scheme **materializes as a bill sundry line** (nature=deduction) carrying scheme ref, rate/amount, `discount_as` account. Snapshot at attach — no live scheme pointer on posted docs.
- Server recomputes discount from `type × value/base` — client never supplies the discount amount directly (fraud vector).

## DNS numbering (document design)

- `document_number_sequences` with a DB unique `dns_scope_uq (company_id, branch_id, fiscal_year_id, sequenceable_type, sequenceable_id)` — no cross-company collisions (R5).
- `consumeNextNumber` is transactional + row-locked (`lockForUpdate`), increments `current_no`. `previewNextNumber` is non-locking UI hint only.
- Skip-ahead paths for gaps/soft-deletes (`preview/consumeNextAvailableNumber`) for sales/credit notes and external clients.
- Every consumed number needs a DB unique index on the target column; catch + retry the `createFromTypeDefaults` race on `dns_scope_uq`.
- Token resolution: most-specific-wins `company → branch → fiscal-year → series`; tokens `{PREFIX} {NUMBER} {YEAR} {FY} {BRANCH}`.

## Purchase / GRN flows

- **One mode per step**: PO submit → status only (never stock/voucher). GRN confirm → stock only (`purchase_in` via stock service); **liability belongs only to the bill**. Bill post → voucher only (stock already received at GRN with direct bills). No `config/purchase.php` toggles.
- GRN confirm is row-locked + idempotent; `quantity_received` per line never exceeds `quantity_ordered` (blocker family `bill_quantity_exceeds_grn_accepted_quantity`). Partial receipts per line; rejection quantity to a rejection line (no stock in).
- GRN cancel after confirm reverses stock (`reverse_purchase_in`); pre-confirm cancel = plain discard (no stock effect).
- Form-created debit note / return does **NOT** cancel the GRN (B12) — the GRN stays confirmed.
- Over-allocation on supplier payments blocked — allocation `min(amount, balance)`.

## Returns / reversals

- Return qty capped at sold per line; keyed on `sales_document_item_id` / bill line, NOT item_id (A20).
- Reversal journal + stock restore at **original line cost** (per-line `unit_cost` snapshot captured at post — never a join to current master).
- Sundries & VAT/TDS reverse **proportionally** on return against the original taxable base; the v1 `amount>0` filter is dropped (A24).

## Tests to include

Double-post protection (concurrent post), DR=CR, wrong-total rejection, GRN/receive boundaries, sundry snapshot immutability, round_off ordering, DNS uniqueness, returns cap, client-total rejection.