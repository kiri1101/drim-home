<?php

declare(strict_types=1);

namespace App\Enums;

enum BillingPeriod: string
{
    case MONTHLY = 'monthly';
    case YEARLY = 'yearly';
    case LIFETIME = 'lifetime';

    public function label(): string
    {
        return match ($this) {
            self::MONTHLY => 'Monthly',
            self::YEARLY => 'Yearly',
            self::LIFETIME => 'Lifetime',
        };
    }

    public function days(): int
    {
        return match ($this) {
            self::MONTHLY => 30,
            self::YEARLY => 365,
            self::LIFETIME => 365 * 100,
        };
    }
}
