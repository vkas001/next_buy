---
paths:
  - 'ibiz_frontend_v2/src/**'
---

# Src

## Vendor CSS bundles with Tailwind preflight must load inside a cascade layer
Any third-party CSS that bundles a Tailwind preflight reset (e.g. `@zener/nepali-datepicker-react/index.css` has `* { --tw-translate-x: 0; ... }`) will override every layered Tailwind transform utility (translate-y-full, -translate-x-1/2, rotate-*, scale-*) if it loads unlayered — even when lazy-loaded via a component import. Load such CSS once in `src/index.css` with `@import "..." layer(components)` (AFTER `@import "tailwindcss"`), and never `import` the package CSS from components.

Use `layer(components)`, NOT a `layer(vendor)` declared first: `components` sits between Tailwind's `base` and `utilities`, so the vendor's own box-model utilities (`.zener-p-*`, `.zener-m-*`, `.zener-border`, …) still beat the base preflight `* { margin:0; padding:0; border:0 solid }`, while its `--tw-*` reset still loses to `utilities`. A pre-base `vendor` layer strips the vendor's own padding/borders/spacing and changes its look.

## Multi-instance windows with per-entity uniqueness
When creating windows that should allow one instance per entity (e.g. one setup window per company, one detail window per tenant), use the `id` option in `launchApp()` with a unique ID like `company-setup-${entity.id}`. Do NOT add to `MULTI_INSTANCE_APPS` — that allows unlimited instances. The `id` option automatically focuses existing windows with the same ID and creates new ones with different IDs. Also skip the single-instance check in OSContext when `opts.id` is provided.

## Form validation MUST use zod + react-hook-form (never inline if/toast checks)
Every form in the frontend must be validated with `zod` + `react-hook-form` + `@hookform/resolvers`. Do NOT add inline `if (...)` / `toast.error()` validation in submit handlers. Schema rules must mirror the Laravel FormRequest/Validator rules for the same entity (same field names, types, ranges, enums, required/nullable). Follow the layer structure documented in `ibiz_frontend_v2/AGENTS.md` Rule 14:
- schemas in `src/lib/validation/schemas/<module>.ts` built on primitives from `src/lib/validation/primitives.ts`
- `useAppForm` from `src/lib/hooks/useAppForm.ts`
- fields via `src/components/FormField/FormField.tsx`
- FIELDS-array CRUD modals via `src/components/CrudFormModal/CrudFormModal.tsx`
- hydrate server 422 errors with `setServerErrors(error)`

## Backend validation rule changes must be mirrored in the zod schema in the same change
When a Laravel FormRequest / Validator::make rule is added or changed, update the matching schema in `src/lib/validation/schemas/` in the same change so the frontend never over- or under-validates relative to the API. Use the Laravel→zod mapping table in `ibiz_frontend_v2/AGENTS.md` Rule 14.
