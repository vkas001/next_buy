<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

enum SyncDirection: string
{
    case Pull = 'pull';
    case PushEmployees = 'push_employees';
    case PushBiometrics = 'push_biometrics';
}
