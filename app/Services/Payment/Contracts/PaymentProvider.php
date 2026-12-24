<?php

declare(strict_types=1);

namespace App\Services\Payment\Contracts;

use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentRedirect;
use App\Services\Payment\Data\PaymentVerification;

interface PaymentProvider
{
    public function initialize(PaymentIntent $intent): PaymentRedirect;

    public function verify(string $reference): PaymentVerification;

    public function referenceFromCallback(array $payload): ?string;
}
