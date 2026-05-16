<?php

declare(strict_types=1);

namespace App\Enums;

enum PlanAudience: string
{
    case AGENT = 'agent';
    case RENTER = 'renter';

    public function label(): string
    {
        return match ($this) {
            self::AGENT => 'Agent',
            self::RENTER => 'Renter',
        };
    }
}
