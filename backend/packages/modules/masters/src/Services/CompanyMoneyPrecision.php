<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Illuminate\Database\Eloquent\Model;

/**
 * Request-scoped resolver for the active company's operational money precision.
 *
 * `CompanyCurrencySetting` is the single operational source of truth (R58/R59);
 * this keeps one lookup per request and never infers the factor from a currency
 * code. When no setting exists it returns the factor-100 defaults, so existing
 * factor-100 companies behave exactly as before.
 */
class CompanyMoneyPrecision
{
    private ?MoneyPrecision $precision = null;

    private bool $resolved = false;

    public function current(): MoneyPrecision
    {
        if (! $this->resolved) {
            $setting = CompanyCurrencySetting::query()->first();
            $this->precision = MoneyPrecision::fromSetting($setting);
            $this->resolved = true;
        }

        return $this->precision;
    }

    /** Drop the cache (after a settings write, or when the company context changes). */
    public function forget(): void
    {
        $this->precision = null;
        $this->resolved = false;
    }

    /** Snapshot to stamp on a posted document. */
    public function snapshot(): array
    {
        return $this->current()->snapshot();
    }

    /**
     * Freeze the active company's money precision onto a document header.
     *
     * `currency_id` / `currency_code` come from the company's base currency
     * (a company-tier `currencies` row) and the factor/scales/rounding from the
     * money-precision snapshot (R58/R59). The document's amounts were computed
     * with this precision, so stamping once — when the document is created —
     * means a later `CompanyCurrencySetting` change can never reinterpret it.
     */
    public function stamp(Model $document): Model
    {
        $setting = CompanyCurrencySetting::query()->first();
        $snapshot = MoneyPrecision::fromSetting($setting)->snapshot();
        $currency = $setting?->baseCurrency;

        return $document->forceFill([
            'currency_id' => $currency === null ? null : (int) $currency->id,
            'currency_code' => $currency?->code,
            'amount_factor' => $snapshot['factor'],
            'calculation_scale' => $snapshot['calculation_scale'],
            'posting_scale' => $snapshot['posting_scale'],
            'rounding_method' => $snapshot['rounding_method'],
        ]);
    }
}
