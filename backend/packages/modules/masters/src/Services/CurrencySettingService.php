<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\CurrencySetting;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tenant-tier currency settings (the legacy `currency_settings` table).
 *
 * Distinct from the company-tier CompanyCurrencySetting register: this model
 * is a simple per-company display record seeded from MastersDatabaseSeeder.
 */
class CurrencySettingService
{
    public function listing(): Collection
    {
        return CurrencySetting::query()->orderBy('id')->get();
    }

    public function current(): ?CurrencySetting
    {
        return CurrencySetting::query()->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(array $data, ?int $id = null): CurrencySetting
    {
        $setting = $id !== null
            ? CurrencySetting::findOrFail($id)
            : CurrencySetting::query()->first();

        if ($setting) {
            $setting->update($data);

            return $setting->refresh();
        }

        return CurrencySetting::create($data);
    }

    public function delete(CurrencySetting $setting): void
    {
        $setting->delete();
    }
}
