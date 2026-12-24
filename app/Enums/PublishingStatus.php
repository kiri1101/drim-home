<?php

declare(strict_types=1);

namespace App\Enums;

enum PublishingStatus: string
{
    case ENABLED = 'enabled';

    case AWAITING_IDENTITY = 'awaiting_identity';

    case SUSPENDED = 'suspended';
}
