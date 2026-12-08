<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

enum DeviceMode: string
{
    case Push = 'push';
    case Pull = 'pull';
    case Both = 'both';
}
