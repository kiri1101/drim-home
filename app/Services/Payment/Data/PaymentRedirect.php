<?php

declare(strict_types=1);

namespace App\Services\Payment\Data;

class PaymentRedirect
{
    public function __construct(
        public readonly string $url,
        public readonly array $raw = [],
    ) {}
}
