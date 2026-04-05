<?php

declare(strict_types=1);

namespace App\Enums;

enum ProfileActiveName: string
{
    case PERSONAL = 'personal';
    case BUSINESS = 'business';

    public function label(): string
    {
        return match ($this) {
            self::PERSONAL => 'Personal',
            self::BUSINESS => 'Business',
        };
    }
}
