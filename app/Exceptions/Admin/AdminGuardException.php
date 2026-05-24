<?php

declare(strict_types=1);

namespace App\Exceptions\Admin;

use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when an admin action violates a safety guard — suspending oneself,
 * self-demotion, or removing the last administrator. Renders as a 422 with a
 * machine-readable code so the admin UI can show the precise reason.
 */
class AdminGuardException extends Exception
{
    public function __construct(string $message, public readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
