<?php

declare(strict_types=1);

namespace App\Services\Payment\Data;

use App\Models\Country;
use App\Models\Currency;
use App\Models\User;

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
