<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lightweight categorization for user-submitted reports. Free-text rationale
 * still goes on the report's `details` field; the enum is for filtering /
 * analytics / admin triage.
 */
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
