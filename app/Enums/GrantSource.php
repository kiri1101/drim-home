<?php

declare(strict_types=1);

namespace App\Enums;

enum GrantSource: string
{
    case LAUNCH = 'launch';
    case SIGNUP = 'signup';
    case ACTION = 'action';
    case REFERRAL = 'referral';
    case MANUAL = 'manual';
    case PROMOTION = 'promotion';

    public function label(): string
    {
        return match ($this) {
            self::LAUNCH => 'Launch promo',
            self::SIGNUP => 'Signup trial',
            self::ACTION => 'Action earned',
            self::REFERRAL => 'Referral',
            self::MANUAL => 'Manual',
            self::PROMOTION => 'Promotion',
        };
    }
}
