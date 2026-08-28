<?php

declare(strict_types=1);

namespace App\Services\Payment\Data;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;

/**
 * What the provider says about a transaction, asked over an authenticated
 * channel. **The only thing a status decision may be based on.**
 *
 * A webhook payload is never sufficient: PayUnit documents no signature at all,
 * and even a signed CinetPay callback is only evidence that someone knew the
 * signing secret. Re-querying makes callback authenticity irrelevant — the worst
 * a forged ping achieves is a redundant lookup on a transaction the attacker
 * does not control.
 */
class PaymentVerification
{
    /**
     * @param  string|null  $amount  what the provider says was actually paid; null when it
     *                               has not been paid, which is the case that matters
     * @param  string|null  $gateway  which provider processed it, null when none has
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly PaymentStatus $status,
        public readonly ?PaymentMethod $method = null,
        public readonly ?string $amount = null,
        public readonly ?string $gateway = null,
        public readonly array $raw = [],
    ) {}

    /**
     * Whether this is safe to treat as money received.
     *
     * Three conditions, not one — and the reason is a real observation rather
     * than caution. PayUnit returns `transaction_status: SUCCESS` on a
     * transaction that was merely *initialised*, with a null amount and a null
     * gateway. Reading the status alone would hand a paid subscription to anyone
     * who opens a checkout page and walks away.
     *
     * So: the provider must say completed, must report an amount, and that amount
     * must match what was asked for.
     */
    public function isSettled(string $expectedAmount): bool
    {
        if ($this->status !== PaymentStatus::COMPLETED) {
            return false;
        }

        if ($this->amount === null) {
            return false;
        }

        return bccomp($this->amount, $expectedAmount, 2) === 0;
    }
}
