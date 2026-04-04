<?php

declare(strict_types=1);

namespace App\Enums;

enum RenterSituation: string
{
    case CurrentlyRenting = 'currently_renting';
    case FirstRental = 'first_rental';
    case PreviouslyRented = 'previously_rented';
    case SearchingForOther = 'searching_for_other';

    public function label(): string
    {
        return match ($this) {
            self::CurrentlyRenting => 'I\'m currently renting',
            self::FirstRental => 'I\'m looking for my first rental',
            self::PreviouslyRented => 'I\'ve rented before but not currently',
            self::SearchingForOther => 'I\'m searching for someone else',
        };
    }
}
