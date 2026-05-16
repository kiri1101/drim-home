<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a payment_transactions row is paying for. Only `subscription_charge`
 * is wired today; future entries (`featured_listing`, `report_purchase`) will
 * slot in without schema changes when those features land.
 */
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
