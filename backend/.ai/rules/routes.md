---
paths:
  - routes/api.php
---

# Routes

## channels.php must be required manually + private channel auth needs tenancy bootstrap
Laravel 11 only loads routes/channels.php when `channels:` is passed to withRouting(); this app doesn't, so require __DIR__.'/channels.php' in routes/api.php or channel guards never register and Broadcast::auth() silently returns null (empty 200). Private-channel auth uses Broadcast::routes(['middleware'=>[HandleCors,'initialize.tenancy.broadcast','auth:api']]) — the initialize.tenancy.broadcast middleware must run BEFORE auth:api so tenant users resolve against the tenant DB. Events on private channels must broadcast to PrivateChannel('tenant.'.$id); frontend authorizer must send the Bearer token + X-Tenant-ID at subscribe time.
