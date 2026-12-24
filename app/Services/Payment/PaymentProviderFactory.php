<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\PaymentGateway;
use App\Services\Payment\Contracts\PaymentProvider;
use App\Services\Payment\Providers\CinetPayProvider;
use App\Services\Payment\Providers\PayUnitProvider;
use RuntimeException;

class PaymentProviderFactory
{
    private const DRIVERS = [
        'cinetpay' => CinetPayProvider::class,
        'payunit' => PayUnitProvider::class,
    ];

    public function for(PaymentGateway $gateway): PaymentProvider
    {
        return $this->make($gateway->code);
    }

    public function default(): PaymentProvider
    {
        return $this->make((string) config('payment.default'));
    }

    public function make(string $code): PaymentProvider
    {
        $driver = self::DRIVERS[$code] ?? null;

        if ($driver === null) {
            throw new RuntimeException("No payment driver is registered for gateway '{$code}'.");
        }

        return app($driver);
    }

    public static function supported(): array
    {
        return array_keys(self::DRIVERS);
    }
}
