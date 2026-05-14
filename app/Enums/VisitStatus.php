<?php

declare(strict_types=1);

namespace App\Enums;

enum VisitStatus: string
{
    case AWAITING_PAYMENT = 'awaiting_payment';
    case PENDING = 'pending';
    case SCHEDULED = 'scheduled';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case DISPUTED = 'disputed';
    case EXPIRED = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::AWAITING_PAYMENT => 'Awaiting Payment',
            self::PENDING => 'Pending',
            self::SCHEDULED => 'Scheduled',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled',
            self::DISPUTED => 'Disputed',
            self::EXPIRED => 'Expired',
        };
    }
}
