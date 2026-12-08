---
paths:
  - 'packages/modules/integrations/**'
---

# Integrations

## Device models are a central catalog; gate provider actions per model
Some provider APIs are model/firmware specific, so the selectable device model lives in the CENTRAL `integration_device_models` table (keyed definition_key+key; seeded by provider modules) and `integration_devices.device_model_key` records the choice, resolved via IntegrationDeviceModelCatalog (central connection — never an Eloquent relation from the company-scoped device). Each row's capabilities/push_versions/auth_modes narrow what the model supports; the device form reads GET /api/company/integrations/device-models?definition_key=. Validate device_model_key with Rule::exists(IntegrationDeviceModel::class,'key')->where('definition_key', ...).
