---
paths:
  - 'app/Http/Controllers/**/*.php'
---

# Controllers

## Always use Form Requests and Resources for controllers
All new controllers must follow the TenantController pattern: use dedicated StoreXxxRequest and UpdateXxxRequest Form Request classes for validation, and XxxResource for JSON responses. Never use inline validation or direct json() responses. Create the request/resource files first, then reference them in the controller.
