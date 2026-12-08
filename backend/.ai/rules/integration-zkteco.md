---
paths:
  - 'packages/modules/integration-zkteco/**'
---

# Integration Zkteco

## ZKTeco iclock devices authenticate by SN + server-issued key, host-bound
ZKTeco PUSH devices do not speak the framework HMAC — do not route them through VerifyDeviceSignature. /iclock/* routes (prefix `iclock`, in routes/iclock.php) run ResolveIntegrationHost + VerifyZktecoDevice: the device is matched by serial_number OR external_id in the company DB (pre-registered, never auto-created), and once the handshake issues `config.server_comm_key` every later request must echo it as `key=`/`pushcommkey=`. Capability checks are model-specific: gate with ZktecoCommandBuilder::supports() (reads integration_device_models capabilities, falling back to the definition). Tests: tests/Feature/Integrations/ZktecoIclockTest.php.

## ZKTeco device key lives encrypted in secret_encrypted, issued at handshake
ZKTeco device auth mirrors the attend_V2 reference: the first handshake (GET /iclock/cdata?options=all with no bound_at and no admin comm_key) issues a key, echoes it as `KEY=` in GET OPTION, and stores it in the ENCRYPTED hidden column `integration_devices.secret_encrypted` (never in the client-serialized `config`); later requests must echo it as key/KEY/pushcommkey. An admin-set `config.comm_key` is authoritative instead. IntegrationDeviceResource redacts secret-ish config keys. OPERLOG/USER/FP/FACE/BIODATA records put the tag before the first field separated by a SPACE (not HT) — ZktecoProtocol::parseRecord handles that.
