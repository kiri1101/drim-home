<?php

declare(strict_types=1);

namespace App\Exceptions\Payment;

use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when a user attempts to start a payment flow before their profile
 * has a `country_id` set. Country drives gateway resolution; without it we
 * cannot pick which gateway to call.
 */
class MissingProfileCountryException extends Exception
{
    public function __construct()
    {
        parent::__construct('Your profile is missing a country — complete onboarding before subscribing.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'PROFILE_COUNTRY_REQUIRED',
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
