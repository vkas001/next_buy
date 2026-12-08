<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

enum IngestStatus: string
{
    case Accepted = 'accepted';
    case Duplicate = 'duplicate';
    case Rejected = 'rejected';
    case Unrouted = 'unrouted';
    case Pending = 'pending';
}
