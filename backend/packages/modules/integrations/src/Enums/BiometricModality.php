<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

enum BiometricModality: string
{
    case Fingerprint = 'fingerprint';
    case Face = 'face';
    case Card = 'card';
    case Pin = 'pin';
    case Other = 'other';
}
