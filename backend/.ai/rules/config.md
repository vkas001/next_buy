---
paths:
  - config/cors.php
---

# Config

## CORS_ALLOWED_ORIGINS_PATTERNS must not start with # or contain commas
config/cors.php explodes CORS_ALLOWED_ORIGINS_PATTERNS on commas, and Laravel's dotenv parser treats a leading `#` as a comment (silently discarding the whole value). Use a single comma-free regex with `~` delimiters, e.g. `CORS_ALLOWED_ORIGINS_PATTERNS=~^https?://([a-z0-9-]+\.)?ibiz\.it$~`. Write .env values with Python, not a shell heredoc (trailing `$#`/`#` gets eaten) and verify with `grep ... | cat -A`.
