---
name: money
description: "Always invoke when a task touches money handling, amounts, monetary columns, currency precision, rounding, quantities vs money, or the money/quantity tolerance policy. Also invoke when implementing storage for sales/purchase/ledger/TDS/sundry/payment/stock-cost amounts, when comparing totals, or when serializing money for hashing or reports. Core rule (R58/R59/R60): money is stored as signed INTEGER minor units (NPR -> paisa, USD -> cents), never float, never decimal; rates stay decimal; quantities stay decimal(19,3). Do not use for pure quantity logic with no money involved."
license: MIT
metadata:
  author: iBizz v2
---

# Money

This app's canonical money policy lives in `docs/v2-ledger-design.md` §1.4 (R58/R59/R60). Every module (ledger, sales, purchase, stock cost, TDS, sundries, payments, IRD/CBMS) follows this ONE policy. Do not build a money representation per module.

## Storage — integer minor units (R58)

- Every money column stores the **smallest unit of the currency as a signed integer** — NPR → paisa (`1 NPR = 100 paisa`), USD → cents (`1 USD = 100 cents`), JPY → yen (`1 JPY`).
- Signed integers allow negatives (returns, credits, reversals). **No float, no decimal.** This replaced the old `decimal(19,4)` money storage.
- Convert at the boundary: `amount_minor = round(amount_major × 10^decimal_places)`.
- **Quantity is NOT money** — quantities stay `decimal(19,3)`.

## Rates stay decimal

- Tax rates, exchange rates, and percentages are **ratios**, not money — keep them as decimal (tax design §2, multicurrency design §2).
- A decimal rate is multiplied against a minor-unit integer; the **product is rounded at post time** to the currency's `decimal_places`/`rounding_method`.

## Computation & authoritative figure

- All money arithmetic runs on **integers** in the minor-unit scale — exact, never binary float.
- **Post-time rounding is the single authoritative figure**: when a document posts, fractional minor units from rate multiplication are rounded via `CompanyCurrencySetting.decimal_places/rounding_method/rounding_precision` (NPR = 2 → paisa). The rounded posted value is what ledger, reports, IRD, and CBMS read.
- The `round_off` sundry (bill-sundry design) forces the document total to the currency precision.

## Tolerance table (R59) — the ONLY tolerances allowed

| Context | Tolerance | Units |
|---|---|---|
| VAT revalidation (posting) | 2 | minor units (0.02 NPR = 2 paisa) |
| Ledger DR=CR / total-agreement | 2 | minor units (0.02 NPR = 2 paisa) |
| Stock availability | 0.0001 | absolute quantity (3dp) |
| Purchase over-receive eligibility | 0.0005 | absolute quantity (3dp GRN) |
| Everything else | exact | none |

- "Exact" means exact comparison. No magic tolerance numbers elsewhere (v1 scattered 5.0/2.0 are banned). If you need a tolerance not on this table, it's a spec violation.

## Hash serialization

- Canonical serialization of money inside hashes/audit uses the **minor-unit integer**, never a decimal, never a float (ledger design §3).

## Render

- Report/invoice formatting converts minor-unit integers back to currency decimals on post of the rounded posted values. Never re-round a posted total differently (rendered total == posted total is a hard requirement).

## Do NOT follow

- Any `decimal(15,2)` or `decimal(19,4)` guidance elsewhere — the integer minor-unit policy is canonical.