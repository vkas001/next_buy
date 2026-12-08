---
name: tax
description: "Always invoke when the task touches the Tax domain: VAT (output/input), TDS, tax categories, tax rates and rate-change history, tax classifications (taxable/exempt/zero_rated/non_vat), tax-inclusive/exclusive extraction, VAT summary report, no-VAT-company rejection, returns reversal of VAT/TDS, or float-free rate casts. Canonical source: docs/v2-tax-design.md (VAT/TDS logic) + docs/v2-ledger-design.md §1.4 (money policy). Do not use for general ledger posting or inventory-only logic with no tax effect."
license: MIT
metadata:
  author: iBizz v2
---

# Tax

Build every VAT/TDS feature off the rules in `docs/v2-tax-design.md`, applying the integer minor-unit money policy from `docs/v2-ledger-design.md` §1.4 (R58/R59).

## Money vs rate (R58)

- **Rates stay decimal, money is integer minor units.** `rate_local`, `rate_imp_exp`, VAT/TDS rates, and exchange rates are decimal ratios. Money columns (tax_amount, VAT sums) are integer minor units (NPR → paisa).
- Cast rate fields as `decimal`, **never `float`** (v1 float-cast binary-float rounding artifacts on VAT math).
- Decimal rate × integer money → round the product at post time to the currency's `decimal_places`/`rounding_method`. The rounded posted value is authoritative.

## Tax classifications (tax-design §1/§2.1)

- Exactly **four** classifications: `taxable`, `exempt`, `zero_rated` (taxable but 0%, exports — recoverable input, no output VAT), `non_vat`.
- Classification derived from `zero_tax_type` + `rate_local` (keep the v1 `determineClassification` path).
- `tax_categories` fields include `company_id, name, type, rate_local, rate_imp_exp, zero_tax_type, tax_on_mrp + mrp_tax_rate + tax_on_mrp_type (exclusive|inclusive), service_tax_rate, is_active, is_default`. Rate history (`tax_rate_changes`) and `local_taxes` are **company-scoped** (R5).

## Rate resolution & effective-date history (tax-design §2.2)

- Resolution precedence: **item price → item variant → item → item group → category default**, each against `tax_rate_changes` filtered by `effective_date <= document date`.
- **Snapshot, never recalc**: a later rate change never rewrites an old invoice or bill. Rate is applied by document date at post.

## Line tax math (tax-design §2.3, sales §3/§5)

- Server computes per-line tax: `qty × unit_price → taxable × rate → tax_amount`. **Never trust client tax amounts**; client totals are inputs only.
- **Inclusive extraction**: `tax = amount × rate / (100 + rate)` when the price is tax-inclusive; exclusive = base × rate.
- Tax computed **after discounts/promotions** (promotion affects the taxable base). All tax/discount snapshots stored per line at post.

## VAT policy & no-VAT rejection (tax-design §3)

- `vat_enabled` = company tax settings **+ seller PAN present** (a registered VAT seller must charge VAT; non-PAN cannot).
- **`assertNoVatWhenDisabled`** — posting a VAT line for a VAT-disabled company → rejected. The guard must **never silently no-op** (fail loud).

## Posting integration & revalidation (tax-design §4)

- Every sales/purchase line stores at post time: `tax_category_id, tax_id, tax_percent, tax_amount, vat_rate` — snapshotted, never re-derived.
- Output VAT (sales) → output-VAT account (C); Input VAT (purchases) → input-VAT account (D), both to configured accounts.
- **Posting revalidation**: recompute VAT from stored line data; block mismatch before posting. Tolerance = **2 minor units (0.02 NPR = 2 paisa)** on the rounded stored tax (tolerance table R59 — no other magic numbers).

## VAT summary report (tax-design §5 — HIGH bug fix)

- **Exclude returns/credit notes** from the sales/purchase VAT sums (or treat as negative output/input).
- Compute taxable/exempt **from line data** (the snapshot), not from unmaintained header columns `taxable_amount`/`non_taxable_amount`.
- Result: `output_vat`, `input_vat`, `net_vat` arithmetically correct; returns reduce. N+1-free SQL SUM with FY/branch/company filters.

## TDS (tax-design §6, purchase §3.4/§4)

- Tables: `tds_categories` (rates), `tds_entries` (per transaction), `purchase_types.tds_applicable`.
- `TdsCalculationService` = `base × rate/100`; withheld at payment time; supplier payable **net of TDS**.
- `tds_entries` carry `company_id` + `branch_id` + `fiscal_year_id` + `entry_date_np`. TDS at returns is reversed **proportionally**.

## Returns reversal (sales §8, purchase §5.2)

- Credit note reverses **output VAT proportionally** (never just the net). Debit note reverses **input VAT + TDS proportionally**.
- Stock reversal via the standard reversal posting pipeline; stock restores at original line cost.