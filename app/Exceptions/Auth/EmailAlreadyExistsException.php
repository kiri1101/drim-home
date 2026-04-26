<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when an OAuth callback returns an email that already belongs to a
 * local account that has not yet linked the provider. Policy B (anti-takeover):
 * we refuse to auto-link and require the user to log in with their password
 * first, then explicitly link the social account from settings.
 */
class EmailAlreadyExistsException extends Exception
{
    public function __construct(
        public readonly string $email,
        public readonly string $provider,
    ) {
        parent::__construct('An account with this email already exists. Please sign in with your password first to link your social account.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'EMAIL_EXISTS_REQUIRES_LINK',
            'email' => $this->email,
            'provider' => $this->provider,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
