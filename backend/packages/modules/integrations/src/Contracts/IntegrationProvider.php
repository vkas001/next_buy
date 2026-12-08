<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

/**
 * Base marker for a device provider. Every provider implements this plus one or
 * more capability interfaces (PushesAttendance, PullsAttendance, …).
 */
interface IntegrationProvider
{
    /**
     * Validate/normalize a device's non-secret config for this provider.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function validateConfig(array $config): array;
}
