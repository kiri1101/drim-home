<?php

declare(strict_types=1);

namespace App\Enums;

enum CampaignType: string
{
    case LAUNCH_PROMO = 'launch_promo';
    case SIGNUP_TRIAL = 'signup_trial';
    case ACTION_EARNED = 'action_earned';
    case REFERRAL = 'referral';
    case MANUAL = 'manual';
    case PROMOTION = 'promotion';

    public function label(): string
    {
        return match ($this) {
            self::LAUNCH_PROMO => 'Launch promo',
            self::SIGNUP_TRIAL => 'Signup trial',
            self::ACTION_EARNED => 'Action earned',
            self::REFERRAL => 'Referral',
            self::MANUAL => 'Manual',
            self::PROMOTION => 'Promotion',
        };
    }
}
