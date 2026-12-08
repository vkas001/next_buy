---
name: payments
description: "Always invoke when the task touches payments: payment intents/refunds, gateway integrations (khalti/eSewa etc.), verify callbacks/webhooks, capture/settlement/void/refund state machine, idempotency keys, payment receipts (SalesPayment/SupplierPayment), AR/AP settlement and payment allocation, or payment amount verification. Canonical source: docs/v2-payments-design.md + sales/purchase payment sections. Do not use for general ledger posting (see accounting skill) or for gateway-agnostic math."
license: MIT
metadata:
  author: iBizz v2
---

# Payments

Build payment features on `docs/v2-payments-design.md`. Money amounts are integer minor units (paisa/cents), never float (ledger §1.4 / money skill).

## Data model

- `payment_intents`: `id, tenant_id, company_id, branch_id, sales_document_id, gateway, gateway_intent_id, idempotency_key (uuid, UNIQUE), amount (integer minor units, server-computed), currency, status, callback_reference, error_code, created_by, timestamps`. This is the **durable record** of a gateway interaction.
- `payment_refunds`: `id, payment_intent_id, amount, reason, gateway_refund_id, status, timestamps`.
- `SalesPayment` created/appended **only after a verified capture**; gains `payment_intent_id`, `gateway`, `gateway_reference`, masked card fields (last4/brand from gateway — never raw). Store `gateway_intent_id` / `gateway_refund_id` so the core holds provider references, not card data.

## State machine (R44)

`initiated → authorized → captured → settled → refunded | partially_refunded`; `authorized → voided | failed | cancelled`; terminal `failed/cancelled/voided/refunded`. A verified capture appends SalesPayment using the SAME `payment_status` vocabulary as the intent. Document-level `paid|partial|unpaid` is **derived** (Σ netPaidAmount vs total), never stored independently.

## Idempotency & server authority

- Every intent carries one `idempotency_key` (uuid, unique); duplicate callbacks/verifies are no-ops — never double-post. Error code `already_finalized` for replays (R4).
- `amount` is **server-computed**; the client supplies payment-method selection, never the amount. On callback/verify: signature-verify AND gateway-paid amount == server total; mismatch → `amount_mismatch`.

## Verify callbacks & webhooks

- Finalization always happens server-side via `verify`; the browser callback route never posts on its own.
- Signed callbacks only — verify SQL/HMAC signature before any ledger effect; failure → `signature_invalid`.
- Failure/abandon: payment marked failed/pending; the sale **stays draft** (resumable, switch to cash/POS).
- `POST /api/v2/payments/webhooks/{gateway}` — provider callback endpoint, signature-verified instead of RBAC, exempt from user auth but tenant-scoped via the gateway signature, and **still throttled** (per gateway-IP and per signature-key; R26). Never unthrottled.

## Advise & settlement

- `refund()` only on a `captured`/`settled` payment → `refunded|partially_refunded`; receipts and ledger reverse proportionally.
- Settlement: `captured → settled`; settled can still refund. Distribution per gateway schedule is not the core's concern.

## Security

- No card data at all — hosted checkout / native SDK tokenization only (PCI-SAQ-A max). No card numbers, tokens, or gateway secrets in logs or error payloads — redact (R8).
- Intents carry `tenant_id + company_id + branch_id` (R1/R5); cross-tenant intent rejected → `intent_not_found`. Deep links carry only a signed gateway reference.
- Core posts only through the `PaymentGateway` interface; `ManualGateway` empty default; adapters never touch core posting.

## AR/AP settlement

- Receipts via `postReceipt` / `postReceiptsForExistingPayments`; allocation `min(amount, balanceDue)`. Over-allocation blocked. TDS withheld for suppliers at payment time.