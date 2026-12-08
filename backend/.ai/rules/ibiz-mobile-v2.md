---
paths:
  - 'ibiz_mobile_v2/*'
  - 'ibiz_mobile_v2/**'
---

# Ibiz Mobile V2

## Expo-router cold-start dev warning is known-upstream (#49378)
The boot-time dev-only "Can't perform a React state update on a component that hasn't mounted yet" (no src/ frames; owner stack ContextNavigator → ExpoRoot → App) is expo-router's native Linking.getInitialURL() promise resolving before NavigationContainer commits, hitting the forked setLastUnhandledLink (fork/useLinking.native.js → fork/NavigationContainer.js). Not an app bug; self-heals when expo-router drops the onUnhandledLinking fork (react-navigation removed it in commit 57949c5; expo-router 57.x still carries it, so in-range upgrades won't fix it). Don't chase it; don't apply blanket LogBox suppression.

## Mobile is real-API now — do not reintroduce the mock layer
ibiz_mobile_v2 is past MOB-0: data flows through apiRequest() in src/lib/api/client.ts against the live backend (26 modules, api.json). src/mock/ is a legacy seed/demo shim only (still imported by modules/attendance and modules/env) — never add new mock dependencies, and never compute totals/status/numbering client-side (the server is authoritative; send inputs only). Money stays integer paisa, format via formatPaisa(). Gate features with useFeatureGate()/TAB_ROUTES using a realm (central/tenant/company) + backend `{module}:{action}` permission, never role names. When adding a backend module to mobile: composer dump-autoload --no-scripts + package:discover + scramble:export in ibiz_backend_v2 first (a bare dump-autoload hangs on post-scripts and a stale bootstrap/cache/packages.php silently hides 15 of 26 modules from the spec).
