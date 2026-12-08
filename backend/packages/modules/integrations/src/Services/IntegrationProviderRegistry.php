<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

use Ibiz\Modules\Integrations\Contracts\IntegrationProvider;
use Ibiz\Modules\Integrations\Models\IntegrationCredential;
use InvalidArgumentException;

/**
 * Maps a definition `key` to a provider factory. Provider modules register
 * their factories in `register()` (mirrors the payment-gateway GatewayRegistry).
 */
class IntegrationProviderRegistry
{
    /** @var array<string, callable(?IntegrationCredential): IntegrationProvider> */
    private array $factories = [];

    /** @param callable(?IntegrationCredential): IntegrationProvider $factory */
    public function register(string $definitionKey, callable $factory): void
    {
        $this->factories[$definitionKey] = $factory;
    }

    public function has(string $definitionKey): bool
    {
        return isset($this->factories[$definitionKey]);
    }

    public function make(string $definitionKey, ?IntegrationCredential $credentials = null): IntegrationProvider
    {
        if (! isset($this->factories[$definitionKey])) {
            throw new InvalidArgumentException("No integration provider registered for definition [{$definitionKey}].");
        }

        return ($this->factories[$definitionKey])($credentials);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->factories);
    }
}
