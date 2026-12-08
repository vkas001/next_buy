---
name: multicurrency
description: "Always invoke when the task touches currencies, exchange rates, multi-currency documents, base vs document currency, conversion, rounding per currency, revaluation, or import/export rates (rate_imp_exp). Canonical sources: docs/v2-multicurrency-design.md + ledger §4.4 (minor-unit money). Do not use for single-currency NPR-only math."
license: MIT
metadata:
  author: iBizz v2
---

# Multi-Currency

Build multi-currency features on `docs/v2-multicurrency-design.md`. Money is stored in **integer minor units per currency** (money skill / ledger §1.4): NPR → paisa, USD → cents, JPY → yen; `amount_minor = round(amount_major × 10^decimal_places)`.

## Currency model

- `currencies`: `id, company_id (or global), code, name, symbol, is_base, is_active, is_default, sort_order`. `currency_settings` per company: base currency, display currencies, rate source, rounding.
- **Base currency per company — NPR default**, changeable only when no posted transactions exist in the old base; the change is audited.

## Exchange rates (snapshot, never recalc)

- `exchange_rates`: `id, company_id, from_currency, to_currency, rate (decimal), effective_date, source (manual|api|IRD/CBMS), created_by, timestamps`. Rate is a **decimal ratio** — never integer, never float-internal.
- Rate resolved **by effective date as-of document date** — a snapshot at transaction time; a later rate change never revalues old documents (same no-recalc rule as tax).

## Documents & conversion

- A document carries `base_currency_id` + `base_amount` (the authoritative ledger value — the ledger always posts in **base**), and `document_currency_id` + `document_amount` + `exchange_rate` (snapshotted at post).
- Conversion is **server-side only** — client sends document currency + optional rate; server computes base with the effective-date rate; never trust client-computed base amounts.

## Reporting

- Reports in base by default; a **display-currency toggle** re-denominates at the report date's rate, clearly marked "re-denominated, not re-posted".
- AR/AP aging converted at report date for consolidated views.
- Revaluation at FY close posts a revaluation journal (asset/liability accounts only), DR/CR to a revaluation account; never silently to P&L.

## Import/Export & IRD/CBMS

- Import/export documents use `rate_imp_exp` (tax design) and may be foreign-currency; CBMS/IRD submission is in NPR (government requirement) converting at document date, as a snapshot.