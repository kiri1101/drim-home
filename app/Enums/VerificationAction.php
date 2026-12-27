<?php

declare(strict_types=1);

namespace App\Enums;

enum VerificationAction: string
{
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case RESUBMITTED = 'resubmitted';
    case VIEWED = 'viewed';
    case WITHDRAWN = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => 'Submitted',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            self::RESUBMITTED => 'Resubmitted',
            self::VIEWED => 'Viewed',
            self::WITHDRAWN => 'Withdrawn',
        };
    }
}
