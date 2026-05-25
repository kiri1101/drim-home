<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when an OAuth callback presents a state token that fails integrity
 * validation — malformed, signature mismatch, expired, or already consumed.
 * Every one of these signals an untrusted or replayed callback, so it renders
 * as a 403 rather than leaking the specific failure as a server error.
 */
class InvalidOAuthStateException extends Exception
{
    public function __construct(string $message = 'Invalid or expired OAuth state.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'INVALID_OAUTH_STATE',
        ], Response::HTTP_FORBIDDEN);
    }
}
