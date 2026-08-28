<?php

declare(strict_types=1);

namespace App\Services\Payment\Data;

use App\Models\Country;
use App\Models\Currency;
use App\Models\User;

/**
 * Everything a provider needs to start a charge, in provider-neutral terms.
 *
 * The reference is ours, not theirs. Both providers accept a merchant-supplied
 * transaction id and key their status lookups on it, which is what lets the
 * verification path stay identical across drivers.
 */
class PaymentIntent
{
    public function __construct(
        public readonly User $user,
        public readonly Country $country,
        public readonly Currency $currency,
        public readonly string $reference,
        public readonly string $amount,
        public readonly string $description,
        public readonly string $returnUrl,
        public readonly string $notifyUrl,
    ) {}
}
