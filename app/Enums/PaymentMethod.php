<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case MTN_MOMO = 'mtn_momo';
    case ORANGE_MONEY = 'orange_money';
    case VISA = 'visa';
    case MASTERCARD = 'mastercard';

    public function label(): string
    {
        return match ($this) {
            self::MTN_MOMO => 'MTN Mobile Money',
            self::ORANGE_MONEY => 'Orange Money',
            self::VISA => 'Visa',
            self::MASTERCARD => 'Mastercard',
        };
    }
}
