<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentPurpose: string
{
    case SUBSCRIPTION_CHARGE = 'subscription_charge';

    public function label(): string
    {
        return match ($this) {
            self::SUBSCRIPTION_CHARGE => 'Subscription charge',
        };
    }
}
