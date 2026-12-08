<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

enum CommandStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Acked = 'acked';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
