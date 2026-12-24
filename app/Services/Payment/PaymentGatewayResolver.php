<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Exceptions\Payment\NoGatewayConfiguredException;
use App\Models\Country;
use App\Models\Currency;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\DB;

class PaymentGatewayResolver
{
    public function resolve(Country $country, Currency $currency): PaymentGateway
    {
        $row = DB::table('country_currency_gateway')
            ->where('country_id', $country->id)
            ->where('currency_id', $currency->id)
            ->orderByDesc('is_default')
            ->first();

        if (! $row) {
            throw new NoGatewayConfiguredException($country, $currency);
        }

        $gateway = PaymentGateway::where('id', $row->payment_gateway_id)
            ->where('is_active', true)
            ->first();

        if (! $gateway) {
            throw new NoGatewayConfiguredException($country, $currency);
        }

        return $gateway;
    }
}
