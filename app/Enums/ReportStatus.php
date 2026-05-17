<?php

declare(strict_types=1);

namespace App\Enums;

enum ReportStatus: string
{
    case PENDING = 'pending';
    case UPHELD = 'upheld';
    case DISMISSED = 'dismissed';
    case WITHDRAWN = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::UPHELD => 'Upheld',
            self::DISMISSED => 'Dismissed',
            self::WITHDRAWN => 'Withdrawn',
        };
    }
}
