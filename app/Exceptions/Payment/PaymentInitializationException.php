<?php

declare(strict_types=1);

namespace App\Exceptions\Payment;

use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when the upstream gateway rejects an initialization request.
 * The original payload from the gateway is preserved for debugging in
 * `payment_transactions.gateway_response`; the user sees a generic message.
 */
class PaymentInitializationException extends Exception
{
    public function __construct(string $message = 'Payment initialization failed. Please try again.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'PAYMENT_INITIALIZATION_FAILED',
        ], Response::HTTP_BAD_GATEWAY);
    }
}
