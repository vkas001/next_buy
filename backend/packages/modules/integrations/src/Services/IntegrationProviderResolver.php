<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

use Ibiz\Modules\Integrations\Contracts\IntegrationProvider;
use Ibiz\Modules\Integrations\Models\IntegrationCredential;

/**
 * Resolves a definition key to a provider instance, injecting the company's
 * active credentials when present.
 */
class IntegrationProviderResolver
{
    public function __construct(private readonly IntegrationProviderRegistry $registry) {}

    public function resolve(string $definitionKey): IntegrationProvider
    {
        $credentials = IntegrationCredential::query()
            ->where('definition_key', $definitionKey)
            ->where('is_active', true)
            ->first();

        return $this->registry->make($definitionKey, $credentials);
    }
}
