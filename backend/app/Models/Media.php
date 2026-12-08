<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\CompanyScoped;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/**
 * Tier-aware media model.
 *
 * Spatie resolves the `media` table through the related model's connection.
 * Under the three-tier setup the default connection is the central DB, so media
 * attached to a company-scoped model would otherwise land in the central DB.
 *
 * This mirrors {@see CompanyScoped}: media follows the active
 * company connection when a company context is set, and otherwise falls back to
 * the model/default connection (central for central-tier media).
 */
class Media extends BaseMedia
{
    /**
     * @return string|null
     */
    public function getConnectionName()
    {
        if (isset($this->connection) && $this->connection !== null) {
            return $this->connection;
        }

        if (config('tenant.company_id') !== null && tenancy()->initialized) {
            return 'company';
        }

        return parent::getConnectionName();
    }
}
