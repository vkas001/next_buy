---
paths:
  - 'app/Services/Ird/**'
---

# Ird

## IRD PAN lookup needs Playwright + PHP-FPM, not mod_php
IrdPanService shells out to tools/ird-pan-search.mjs (Node + Playwright). Two deployment requirements: (1) `playwright` npm package AND `npx playwright install chromium` must be present, with PLAYWRIGHT_BROWSERS_PATH pointed at a volume that has space; (2) the serving vhost must run PHP-FPM, not mod_php — under apache2handler `proc_open()`-ing the Node child kills the PHP worker (browser sees `signaled with signal "5"`). A fresh deploy that omits either fails with that signal-5 error.
