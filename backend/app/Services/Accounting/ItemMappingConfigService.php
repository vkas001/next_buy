<?php

namespace App\Services\Accounting;

use Ibiz\Modules\Setup\Models\TaxSetting;

class ItemMappingConfigService
{
    public function isAutoMappingEnabled(int $companyId): bool
    {
        $setting = TaxSetting::withoutGlobalScope('tenant_filter')
            ->where('company_id', $companyId)
            ->first();

        if (! $setting || ! $setting->additional_tax_caption) {
            return true;
        }

        $config = json_decode($setting->additional_tax_caption, true);
        if (! is_array($config)) {
            return true;
        }

        return $config['auto_item_mapping'] ?? true;
    }

    public function setAutoMappingEnabled(int $companyId, bool $enabled): void
    {
        $setting = TaxSetting::withoutGlobalScope('tenant_filter')
            ->firstOrCreate(
                ['company_id' => $companyId],
                ['enable_vat' => false, 'default_tax_rate_1' => 13]
            );

        $existing = $setting->additional_tax_caption
            ? (json_decode($setting->additional_tax_caption, true) ?: [])
            : [];

        $existing['auto_item_mapping'] = $enabled;
        $setting->additional_tax_caption = json_encode($existing);
        $setting->save();
    }
}

