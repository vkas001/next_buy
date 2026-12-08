---
name: inventory
description: "Always invoke when the task touches inventory/stock: items and SKUs/barcodes, stock movements and the stock-movement ledger, GRN stock-in, stock valuation (weighted avg / FIFO), COGS, stock flags (is_stock_reserved/is_stock_deducted), item-account mappings, item auto-creation, stock availability, purchase over-receive, batches/expiry, or stock register/reports. Canonical sources: docs/v2-inventory-design.md, v2-purchase-design.md, v2-ledger-design.md (§9b auto-creation). Do not use for document billing without stock effect, or pure ledger work."
license: MIT
metadata:
  author: iBizz v2
---

# Inventory

Build stock features on the rules in `docs/v2-inventory-design.md` (D5/D6) + purchase GRN flows.

## One stock conduit (R3)

- **All quantity changes flow through `StockMovementService::postMovement`**. No module mutates `stock_master` directly; no bypass copies in external/API paths. Violating this breaks the valuation + COGS ledger.

## Movement ledger model

- Tables: `stock_master` (current/available/reserved/unit_qty, `average_cost`, valuation), `stock_transactions` (append-only: reference_type/id, quantity, unit_cost, direction, fiscal_year), `stock_batches`, `stock_period_balances` (FY/period for register reports).
- Canonical movement types: `opening · purchase_in · sale_out · sale_return_in · purchase_return_out · transfer_out · transfer_in · adjustment_up · adjustment_down · damage · production_in · production_out · reverse_*`.
- Reversal = mirror movement (`reverseMovement`); the original is immutable; reversal-not-edit (R5).
- FY close carry-forward via `postMovement` opening rows + `stock_period_balances`; never direct `stock_master` mutation.

## Negative stock & reserved availability

- Outbound that would go negative is **blocked** unless company setting `allow_negative_stock = true` — explicit, never silent (v1 default was true; default is now FALSE). Inbound always allowed.
- `available_quantity = current − reserved`, maintained on `stock_master`; **stock availability at post uses `available_quantity`**.
- Reservation & deduction: every post must **consume reservations atomically with the movement** in the same transaction. Flags (`is_stock_reserved`/`is_stock_deducted`/`is_accounting_posted`) are pipeline-owned, never client-writable. Reserve on sales order/quotation; release on cancel/expiry/decline. Reservations are branch-scoped.

## Valuation

- **Default = weighted average cost** (company-configurable): `new_avg = (old_qty×old_avg + in_qty×in_cost) / (old_qty + in_qty)`.
- **FIFO = per-company option** (pharmacy/perishables): deplete oldest batch cost first; needs batch-level cost tracking.
- `stock_master.valuation = main_unit_qty × average_cost`, updated **inside** the `postMovement` transaction.
- Costing method is company setting; the ledger/history never changes for old documents.
- **Returns restore stock at the original line cost** — per-line `unit_cost` snapshot captured at post, never a join to current master (sale return in / purchase return out at stored cost).
- COGS runs through the company costing method; any bypass corrupts COGS.

## GRN flows (purchase design)

- GRN confirm = **stock only**, one mode: `purchase_in` via `postMovement` + record `accepted_quantity` on PO lines. No supplier liability at GRN; liability belongs to the bill.
- Row-locked + idempotent confirm; cannot double-receive a line beyond `quantity_ordered`. Partial receipts per line. Rejection qty goes to a rejection line (no stock in).
- GRN cancel (confirmed → cancelled) reverses stock; pre-confirm cancel is plain discard.

## Units & items

- `ItemUnit { name, short_name, conversion_factor, is_main }`; `is_main = 1.0`, others relative. Validate factor>0 and main=1.0 at create. All movements normalize to main unit; keep entered unit + `quantity_in_unit` + `unit_id`.
- SKU/barcode unique per company; sequence-style or explicit. `track_inventory=false` → service item: no stock rows, no movements.
- Batch/expiry lifecycle: FIFO-by-expiry outbound; statuses `active → depleted | expired | blocked`; blocked batches can't be sold.

## Accounts & auto-creation

- Account source for any line carrying an `item_id`: **`item_account_mappings`** (sales/purchase/inventory/COGS/return accounts, optional branch override), resolved at post time; fallback to classification-name resolution. The posting service never hand-picks per-module accounts.
- Item auto-creation by SKU/barcode that doesn't exist — configurable per company, same find-or-create pattern as `ensureAccountingForParty`, server-side, RBAC-gated, idempotent.

## Tolerances (R59)

- Stock availability tolerance `0.0001` absolute quantity; purchase over-receive eligibility `0.0005` absolute quantity (3dp GRN quantities); all else exact. Money is integer minor units (money skill).