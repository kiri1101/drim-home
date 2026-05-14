<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a renter is paying for the visit fee at booking time.
 *
 * `wallet` — synchronous debit from the renter's existing wallet balance.
 *           Same flow as Phase 5 / 6: insufficient balance hard-errors.
 *
 * `gateway` — async path. Visit is created in awaiting_payment, the renter
 *            is redirected through the country-resolved payment gateway,
 *            and on webhook completion the funds are credited to the wallet
 *            then immediately debited to escrow (maintains closed-loop).
 *            Abandoned payments are auto-cancelled by the cleanup job after
 *            `visits.payment_timeout_minutes`.
 */
enum BookingPaymentMethod: string
{
    case WALLET = 'wallet';
    case GATEWAY = 'gateway';

    public function label(): string
    {
        return match ($this) {
            self::WALLET => 'Wallet',
            self::GATEWAY => 'Payment gateway',
        };
    }
}
