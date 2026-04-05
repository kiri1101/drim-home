<?php

declare(strict_types=1);

namespace App\Enums;

enum MarketActivityType: string
{
    case RENT = 'rent';
    case SALE = 'sale';

    public function label(): string
    {
        return match ($this) {
            self::RENT => 'Rent',
            self::SALE => 'Sale',
        };
    }
}
