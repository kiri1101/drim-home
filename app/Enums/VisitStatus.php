<?php

declare(strict_types=1);

namespace App\Enums;

enum VisitStatus: string
{
    case PENDING = 'pending';
    case SCHEDULED = 'scheduled';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case DISPUTED = 'disputed';
    case EXPIRED = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::SCHEDULED => 'Scheduled',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled',
            self::DISPUTED => 'Disputed',
            self::EXPIRED => 'Expired',
        };
    }
}
