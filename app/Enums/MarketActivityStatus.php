<?php

declare(strict_types=1);

namespace App\Enums;

enum MarketActivityStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case SOLD = 'sold';
    case RENTED = 'rented';
    case ARCHIVED = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::ACTIVE => 'Active',
            self::SOLD => 'Sold',
            self::RENTED => 'Rented',
            self::ARCHIVED => 'Archived',
        };
    }
}
