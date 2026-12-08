<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

enum DeviceStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Error = 'error';
}
