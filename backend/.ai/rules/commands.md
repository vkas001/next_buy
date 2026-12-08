---
paths:
  - 'app/Console/Commands/*.php'
---

# Commands

## Re-sync permissions into all tenant/company DBs after any PermissionRegistry change
Roles/permissions are only written at provision time, so a later PermissionRegistry change (new module, renamed permission) leaves existing tenant/company DBs on a stale vocabulary. The mobile client gates modules on registry permission strings, so a stale company DB silently hides a module even though routes and the registry know about it. After ANY PermissionRegistry edit run `php artisan permissions:sync-databases` (idempotent: updateOrCreate for permissions, syncPermissions for roles). It must switch `database.default` to `company` and call setCompanyConnection() first — the seeder and Spatie models resolve the DEFAULT connection, so seeding the `company` connection without promoting it silently re-writes the tenant DB instead.
