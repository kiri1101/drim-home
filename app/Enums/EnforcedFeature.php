<?php

declare(strict_types=1);

namespace App\Enums;

enum EnforcedFeature: string
{
    case MAX_ACTIVE_LISTINGS = 'max_active_listings';

    public static function slugs(): array
    {
        return array_map(fn (self $feature): string => $feature->value, self::cases());
    }
}
