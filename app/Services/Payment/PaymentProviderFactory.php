<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\PaymentGateway;
use App\Services\Payment\Contracts\PaymentProvider;
use App\Services\Payment\Providers\CinetPayProvider;
use App\Services\Payment\Providers\PayUnitProvider;
use RuntimeException;

/**
 * Maps a gateway code to the driver that speaks it.
 *
 * The code comes from the `payment_gateways` table, so adding a provider is a
 * row plus a class — the pivot decides *which* countries and currencies reach
 * it, and this decides *how* to talk to it. Keeping those separate is what lets
 * a region move provider without a deploy.
 */
class PaymentProviderFactory
{
    /**
     * @var array<string, class-string<PaymentProvider>>
     */
    private const DRIVERS = [
        'cinetpay' => CinetPayProvider::class,
        'payunit' => PayUnitProvider::class,
    ];

    public function for(PaymentGateway $gateway): PaymentProvider
    {
        return $this->make($gateway->code);
    }

    /**
     * The configured default, for callers with no (country, currency) in hand.
     */
    public function default(): PaymentProvider
    {
        return $this->make((string) config('payment.default'));
    }

    public function make(string $code): PaymentProvider
    {
        $driver = self::DRIVERS[$code] ?? null;

        if ($driver === null) {
            /*
             * A gateway row exists but nothing implements it — the exact state
             * this codebase was already in, with `payment_gateways` and the pivot
             * built around a driver layer that had never been written.
             */
            throw new RuntimeException("No payment driver is registered for gateway '{$code}'.");
        }

        return app($driver);
    }

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        return array_keys(self::DRIVERS);
    }
}
