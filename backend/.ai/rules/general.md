---
paths:
  - '**/*.tsx'
  - composer.json
  - .env.example
---

# General

## Promise cleanup guards use `if (cancelled) return` — never invert the flag
In async effects that fetch into state, every guard must read `if (cancelled) return;`. In a `.finally()` that clears a loading flag it MUST be `if (!cancelled) setLoading(false)` — writing `if (cancelled)` clears the spinner only after unmount and leaves the UI stuck forever on success. This bit us in modules/parties/components/PartyProfileForm/PartyProfileForm.tsx and was the only inverted case out of 47 `cancelled` guards in the app. When a request 'hangs', diff this flag before suspecting the backend.

## symfony/yaml is a production dependency despite the lockfile
IrdPanService, ModuleInstallCommand and ModuleManifestParser use Symfony\Component\Yaml\Yaml, but the committed composer.lock lists symfony/yaml under `packages-dev`. A `composer install --no-dev` deploy omits it and seeding/module-install dies with `Class "Symfony\Component\Yaml\Yaml" not found`. Keep `symfony/yaml` in the `require` block (not just require-dev).

## Deployed .env must be group-readable by www-data
On the shared Apache host, `.env` at mode 640 owned aansh:aansh makes config('packages.cdn_url') empty under web (Apache runs as www-data) — every request 500s with `PACKAGES_CDN_URL is not set in .env` even though the CLI reads it fine. Use `chmod 640` + `chgrp www-data .env`, add www-data to the app group, and set Passport oauth-*.key to 660 (600 breaks Apache). Full host setup: ibiz_docs_v2/v2-deployment-runbook.md.
