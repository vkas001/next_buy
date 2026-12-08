<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Currency register lifecycle for the masters module.
 *
 * Holds the search/filter/pagination and write logic out of the HTTP
 * controller; the NRB exchange-rate feed stays in NrbCurrencyApiService.
 */
class CurrencyService
{
    public function listing(?string $search, ?bool $isActive, mixed $perPage = 20): LengthAwarePaginator|Collection
    {
        $query = Currency::query();

        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }

        $search = trim((string) $search);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('symbol', 'like', "%{$search}%");
            });
        }

        $query->orderByDesc('is_active')->orderBy('code');

        if ($perPage !== null) {
            return $query->paginate((int) $perPage);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Currency
    {
        return Currency::create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Currency $currency, array $data): Currency
    {
        $currency->update($data);

        return $currency->refresh();
    }

    public function toggleStatus(Currency $currency): Currency
    {
        $currency->is_active = ! $currency->is_active;
        $currency->save();

        return $currency->refresh();
    }

    public function delete(Currency $currency): void
    {
        $currency->delete();
    }
}
