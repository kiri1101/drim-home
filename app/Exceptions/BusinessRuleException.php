<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when a request targets a resource the caller is allowed to touch, but
 * the action is invalid given the resource's current state or a domain rule —
 * e.g. confirming a cancelled visit, reviewing an incomplete visit, or
 * resubmitting a verification that is already approved.
 *
 * Renders as a 422 with a machine-readable code so the frontend can map the
 * failure to a precise message. Distinct from a 403 (authorization) and from
 * a 404 (resource not found): the resource exists and is the caller's to act
 * on, the action itself is just not permitted right now.
 */
class BusinessRuleException extends Exception
{
    /**
     * @param  array<string, int|float|string|bool|null>  $meta  facts the client needs to act on the refusal (e.g. how many photos are missing); rendered as `meta` only when non-empty
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'BUSINESS_RULE_VIOLATION',
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            ...($this->meta === [] ? [] : ['meta' => $this->meta]),
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
