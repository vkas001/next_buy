---
paths:
  - src/lib/desktopIconsStore.ts
---

# Lib

## Desktop icons are per-user, synced via personalization endpoint
Desktop icon set (ids/labels/customs) is user-specific: `initDesktopIcons(authMode)` loads from the personalization endpoint (per tenant+user+auth_mode) on boot, mutations write to localStorage immediately and debounce-save (700ms) to the server under `desktop_icons`. localStorage is only a seed/cache fallback. Do not treat icon state as global.
