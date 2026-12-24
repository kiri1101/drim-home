<?php

declare(strict_types=1);

namespace App\Exceptions\Payment;

use App\Models\Country;
use App\Models\Currency;
use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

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
