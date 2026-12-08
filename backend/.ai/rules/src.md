---
paths:
  - 'src/**/*.{ts,tsx}'
---

# Src

## Multi-instance windows with per-entity uniqueness
When creating windows that should allow one instance per entity (e.g. one setup window per company, one detail window per tenant), use the `id` option in `launchApp()` with a unique ID like `company-setup-${entity.id}`. Do NOT add to `MULTI_INSTANCE_APPS` — that allows unlimited instances. The `id` option automatically focuses existing windows with the same ID and creates new ones with different IDs. Also skip the single-instance check in OSContext when `opts.id` is provided.
