<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Data;

/**
 * A biometric template record for cross-device sync (encrypted at rest).
 */
final readonly class BiometricRecord
{
    public function __construct(
        public int $employeeId,
        public string $modality,
        public string $templateFormat,
        public string $template,
        public ?int $fingerIndex = null,
        public ?int $quality = null,
        public string $definitionKey = '',
    ) {}
}
