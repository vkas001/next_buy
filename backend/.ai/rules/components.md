---
paths:
  - 'src/components/**'
---

# Components

## Corner radius must come from the OS tokens, never hardcoded
Shell surfaces must honor Settings → Personalization → Window Corner Radius. `themeToVars()` sets BOTH `--glass-radius` and `--control-radius` from `theme.cornerRadius` (Sharp/Rounded/Pill); there is no `--window-radius` var. Use `rounded-[var(--glass-radius)]` (or the `radius-glass` helper class) for window/modal/overlay panels, and `rounded-[var(--control-radius)]` for controls (buttons, inputs, selects, list rows, icon tiles). Do NOT hardcode `rounded-lg`/`rounded-xl`/`rounded-3xl` on shell surfaces — that is what made Modal and GlassOverlay ignore the setting. Circular affordances (e.g. close dots) stay `rounded-full`.
