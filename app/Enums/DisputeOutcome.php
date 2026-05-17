<?php

declare(strict_types=1);

namespace App\Enums;

enum DisputeOutcome: string
{
    case UPHELD = 'upheld';
    case DISMISSED = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::UPHELD => 'Upheld',
            self::DISMISSED => 'Dismissed',
        };
    }
}
