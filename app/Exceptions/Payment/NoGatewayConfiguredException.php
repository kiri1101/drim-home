<?php

declare(strict_types=1);

namespace App\Exceptions\Payment;

use App\Models\Country;
use App\Models\Currency;
use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when no active payment gateway is configured for the
 * (country, currency) tuple a caller is trying to transact in.
 *
 * Active triples are seeded into `country_currency_gateway`. A miss
 * here is either a misconfigured environment, an inactive currency,
 * or a country we have not yet enabled.
 */
class NoGatewayConfiguredException extends Exception
{
    public function __construct(
        public readonly Country $country,
        public readonly Currency $currency,
    ) {
        parent::__construct(sprintf(
            'No active payment gateway is configured for %s in %s.',
            $currency->iso_code,
            $country->iso_code,
        ));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'NO_GATEWAY_CONFIGURED',
            'country' => $this->country->iso_code,
            'currency' => $this->currency->iso_code,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
