<?php

declare(strict_types=1);

namespace App\Enums;

enum WalletTransactionType: string
{
    case TOPUP = 'topup';
    case WITHDRAWAL = 'withdrawal';
    case ESCROW_HOLD = 'escrow_hold';
    case ESCROW_RELEASE = 'escrow_release';
    case ESCROW_REFUND = 'escrow_refund';
    case PLATFORM_FEE = 'platform_fee';

    public function label(): string
    {
        return match ($this) {
            self::TOPUP => 'Top-up',
            self::WITHDRAWAL => 'Withdrawal',
            self::ESCROW_HOLD => 'Escrow Hold',
            self::ESCROW_RELEASE => 'Escrow Release',
            self::ESCROW_REFUND => 'Escrow Refund',
            self::PLATFORM_FEE => 'Platform Fee',
        };
    }

    /**
     * Whether this transaction type increases the wallet balance.
     */
    public function isCredit(): bool
    {
        return in_array($this, [self::TOPUP, self::ESCROW_RELEASE, self::ESCROW_REFUND]);
    }
}
