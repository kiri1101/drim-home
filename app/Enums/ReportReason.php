<?php

declare(strict_types=1);

namespace App\Enums;

enum ReportReason: string
{
    case SCAM = 'scam';
    case FAKE_LISTING = 'fake_listing';
    case MISLEADING = 'misleading';
    case INAPPROPRIATE = 'inappropriate';
    case HARASSMENT = 'harassment';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::SCAM => 'Scam',
            self::FAKE_LISTING => 'Fake listing',
            self::MISLEADING => 'Misleading info',
            self::INAPPROPRIATE => 'Inappropriate content',
            self::HARASSMENT => 'Harassment',
            self::OTHER => 'Other',
        };
    }
}
