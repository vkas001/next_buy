<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

use Ibiz\Modules\Integrations\Models\IntegrationDeviceModel;
use Illuminate\Support\Collection;

/**
 * Reads the central device-model catalog. Kept as a service (not an Eloquent
 * relation on the company-scoped device) because the model rows live on the
 * central connection while devices live in a company DB.
 */
class IntegrationDeviceModelCatalog
{
    /** @var array<string, Collection<int, IntegrationDeviceModel>> */
    private array $forDefinition = [];

    /**
     * @return Collection<int, IntegrationDeviceModel>
     */
    public function forDefinition(string $definitionKey, bool $activeOnly = true): Collection
    {
        if ($activeOnly && isset($this->forDefinition[$definitionKey])) {
            return $this->forDefinition[$definitionKey];
        }

        $query = IntegrationDeviceModel::query()
            ->where('definition_key', $definitionKey);

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        $models = $query
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if ($activeOnly) {
            $this->forDefinition[$definitionKey] = $models;
        }

        return $models;
    }

    public function find(string $definitionKey, ?string $modelKey): ?IntegrationDeviceModel
    {
        if ($modelKey === null || $modelKey === '') {
            return null;
        }

        return $this->forDefinition($definitionKey)->firstWhere('key', $modelKey);
    }
}
