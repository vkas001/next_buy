<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Support;

use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Illuminate\Database\Eloquent\Model;

/**
 * Stamps the active company's money precision onto a company-tier document
 * header when it is first created (R58/R59).
 *
 * This is the single seam that keeps every document header — purchase, sales
 * and vouchers — carrying the factor/scales/rounding in force at creation,
 * without copy-pasting the logic into every service. Because amounts are
 * computed with that precision, the snapshot must be taken at creation, not at
 * post: re-stamping a posted document after a settings change would reinterpret
 * its already-stored amounts.
 *
 * Models created outside an active company context (central/tenant-only code,
 * seeding before the company connection is active) are left untouched.
 */
trait StampsMoneyPrecision
{
    public static function bootStampsMoneyPrecision(): void
    {
        static::creating(function (Model $document): void {
            if (! tenancy()->initialized || config('tenant.company_id') === null) {
                return;
            }

            app(CompanyMoneyPrecision::class)->stamp($document);
        });
    }
}
