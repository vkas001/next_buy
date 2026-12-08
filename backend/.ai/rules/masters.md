---
paths:
  - 'packages/modules/masters/**'
---

# Masters

## Masters module owns document sequencing, templates and currency settings
Masters (ibiz/masters-module) owns the company-tier tables document_number_sequences, document_templates and currency_settings (models Ibiz\Modules\Masters\Models\*, services Ibiz\Modules\Masters\Services\*). Do not re-add these to app/ or packages/modules/setup. Company migration run order is GLOBAL by migration filename (Laravel Migrator::getMigrationFiles sorts by name), not by folder path — so document_templates (2026_02_16_163150) still runs before 14_terminal/16_document/purchase_types even though the masters migration dir is appended after core folders. MastersDatabaseSeeder now seeds DocumentTemplateSeeder + DocumentNumberSequenceSeeder after the six reference seeders; company DBs have no `companies` table so both guard out during provisioning (default/branch/FY rows come from CompanyAccountingBootstrapService).
