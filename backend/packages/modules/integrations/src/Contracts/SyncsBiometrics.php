<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Data\BiometricRecord;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Enrolment and cross-device template sync (roadmap).
 */
interface SyncsBiometrics
{
    /**
     * @return array{synced: int, failed: int, re_enrol_required: int}
     */
    public function syncBiometric(IntegrationDevice $device, BiometricRecord $record): array;
}
