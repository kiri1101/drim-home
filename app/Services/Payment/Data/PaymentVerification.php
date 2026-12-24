<?php

declare(strict_types=1);

namespace App\Services\Payment\Data;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;

class PaymentVerification
{
    public function __construct(
        public readonly PaymentStatus $status,
        public readonly ?PaymentMethod $method = null,
        public readonly ?string $amount = null,
        public readonly ?string $gateway = null,
        public readonly array $raw = [],
    ) {}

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
