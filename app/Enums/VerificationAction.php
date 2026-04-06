<?php

declare(strict_types=1);

namespace App\Enums;

enum VerificationAction: string
{
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case RESUBMITTED = 'resubmitted';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => 'Submitted',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            self::RESUBMITTED => 'Resubmitted',
        };
    }
}
