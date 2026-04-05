<?php

declare(strict_types=1);

namespace App\Enums;

enum EscrowStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case PAID = 'paid';
    case CONFIRMED = 'confirmed';
    case COMPLETED = 'completed';
    case DISPUTED = 'disputed';
    case EXPIRED = 'expired';
    case CANCELLED = 'cancelled';
    case RESOLVED = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::PENDING_PAYMENT => 'Pending Payment',
            self::PAID => 'Paid',
            self::CONFIRMED => 'Confirmed',
            self::COMPLETED => 'Completed',
            self::DISPUTED => 'Disputed',
            self::EXPIRED => 'Expired',
            self::CANCELLED => 'Cancelled',
            self::RESOLVED => 'Resolved',
        };
    }

    /**
     * Whether the escrow funds are still actively held.
     */
    public function isFrozen(): bool
    {
        return in_array($this, [self::PAID, self::CONFIRMED, self::DISPUTED]);
    }
}
