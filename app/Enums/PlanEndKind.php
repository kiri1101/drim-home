<?php

declare(strict_types=1);

namespace App\Enums;

enum PlanEndKind: string
{
    case SUBSCRIPTION = 'subscription';
    case PROMOTION = 'promotion';
    case OFFER = 'offer';

    public function label(): string
    {
        return match ($this) {
            self::SUBSCRIPTION => 'Subscription',
            self::PROMOTION => 'Promotion',
            self::OFFER => 'Offer',
        };
    }
}
