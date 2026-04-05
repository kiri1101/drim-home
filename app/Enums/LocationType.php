<?php

declare(strict_types=1);

namespace App\Enums;

enum LocationType: string
{
    case Country = 'country';
    case City = 'city';
    case Area = 'area';
    case Neighborhood = 'neighborhood';

    public function label(): string
    {
        return match ($this) {
            self::Country => 'Country',
            self::City => 'City',
            self::Area => 'Area',
            self::Neighborhood => 'Neighborhood',
        };
    }
}
