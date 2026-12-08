<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Company-tier currency settings (a singleton row per company database).
 *
 * Owns the list/current/persist/delete logic used by both the masters CRUD
 * surface and the legacy tenant-shell upsert.
 */
class CompanyCurrencySettingService
{
    public function listing(): LengthAwarePaginator
    {
        return CompanyCurrencySetting::query()->paginate(50);
    }

    public function current(): ?CompanyCurrencySetting
    {
        return CompanyCurrencySetting::query()
            ->with(['baseCurrency', 'displayCurrency'])
            ->first();
    }

    /**
     * Create the singleton when absent (or `$upsert` is true), otherwise update
     * the row identified by `$id` (or the current singleton for tenant-shell).
     *
     * @param  array<string, mixed>  $data
     */
    public function persist(array $data, ?int $id = null, bool $upsert = false): CompanyCurrencySetting
    {
        $setting = $id !== null
            ? CompanyCurrencySetting::findOrFail($id)
            : ($upsert ? CompanyCurrencySetting::query()->first() : null);

        if ($setting) {
            $setting->update($data);
        } else {
            $setting = CompanyCurrencySetting::create($data);
        }

        return $setting->load(['baseCurrency', 'displayCurrency']);
    }

    public function delete(int $id): void
    {
        CompanyCurrencySetting::findOrFail($id)->delete();
    }
}
