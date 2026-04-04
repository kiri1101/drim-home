<?php

declare(strict_types=1);

namespace App\Enums;

enum SearchUrgency: string
{
    case Urgent = 'urgent';
    case OneToThreeMonths = 'one_to_three_months';
    case JustBrowsing = 'just_browsing';

    public function label(): string
    {
        return match ($this) {
            self::Urgent => 'Urgently',
            self::OneToThreeMonths => '1-3 months',
            self::JustBrowsing => 'Just browsing',
        };
    }
}
