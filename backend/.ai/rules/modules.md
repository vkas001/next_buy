---
paths:
  - 'packages/modules/**'
---

# Modules

## Row/column layout — 12-column grid for all forms and grids
All form and grid layouts in the iBIZ frontend use the 12-column row/column pattern. Use a `grid grid-cols-12 gap-3` container and wrap every direct child (field or card) in a span cell with explicit column spans — never `grid-cols-2/3/4` containers and never flex rows of fields. Mobile-first: start `col-span-12` and widen at breakpoints. Preserve the replaced layout: 2 cols -> `col-span-12 sm:col-span-6`; 3 cols -> `col-span-12 sm:col-span-6 lg:col-span-4`; 4 cols -> `col-span-12 sm:col-span-6 xl:col-span-3`; mixed rows mix spans (e.g. 6+3+3) that total 12. The span cell is layout only (no label/border/bg); keep the field component's own label and put `.map()` keys on the span cell. Applies to every module (`packages/modules/**`) and shared UI (`src/`): settings pages, detail windows, CRUD modals, dashboards, card grids. See `ibiz_frontend_v2/AGENTS.md` Rule 16.

## Row/column layout — 12-column grid with CONTAINER variants
All form/grid layouts in the iBIZ frontend use a `grid grid-cols-12 gap-3` container with one span cell per child. CRITICAL: use CONTAINER-query variants (`@xl:`, `@4xl:`, `@6xl:`), never viewport breakpoints (`sm:`/`lg:`/`xl:`/`2xl:`), for anything inside an OS window — the window body and root are `@container` (WindowFrame.tsx), so viewport prefixes ignore the window width and layouts stop reflowing when a window is resized. Ladder (window width): 2 cols -> `col-span-12 @xl:col-span-6` (>=36rem); 3 cols -> `@xl:col-span-6 @4xl:col-span-4` (>=56rem); 4 cols -> `@xl:col-span-6 @4xl:col-span-3`; 5-6 cols -> `... @6xl:col-span-2` (>=72rem); small thumbs -> `col-span-6 @lg:col-span-4 @4xl:col-span-3`. A grid nested inside a card requires `@container` on that card so inner spans key off the card width (container queries resolve to the nearest container ancestor). Span cells are layout only (no label/border/bg); `.map()` keys go on the span cell. Viewport prefixes are still correct OUTSIDE windows (e.g. the login screen). See `ibiz_frontend_v2/AGENTS.md` Rule 16.
