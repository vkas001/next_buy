---
paths:
  - 'app/Http/Controllers/**'
---

# Controllers

## OsPersonalizationController: desktop_icons is wholesale-replaced, not merged
`desktop_icons` (frontend desktop icon set) is stored per tenant_id+user_id+auth_mode and MUST NOT be added to $nestedKeys — its `icons`/`customs` arrays are numeric, and array_merge on numeric keys appends instead of replacing. The frontend sends the full block each save, so it is replaced wholesale at the top level.

## Validation rules are mirrored 1:1 in the frontend zod schemas
The frontend validates every form with zod schemas in `ibiz_frontend_v2/src/lib/validation/schemas/` that mirror these FormRequest/Validator rules. When changing a rule here (adding a field, tightening a range, changing an enum, adding unique/required), update the matching zod schema in the SAME change. Never loosen a backend rule without loosening the schema, and never tighten one without tightening the schema — otherwise the frontend blocks valid submits or leaks invalid ones. See the Laravel→zod mapping table in `ibiz_frontend_v2/AGENTS.md` Rule 14.
