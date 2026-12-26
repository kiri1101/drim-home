<?php

declare(strict_types=1);

namespace App\Enums;

enum PromotionStatus: string
{
    case SCHEDULED = 'scheduled';
    case RUNNING = 'running';
    case ENDED = 'ended';
}
