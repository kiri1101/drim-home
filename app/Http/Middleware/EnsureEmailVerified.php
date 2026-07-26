<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks the platform until the account's email address is confirmed.
 *
 * Deliberately not Laravel's own `verified` middleware: that one redirects to a
 * named `verification.notice` route this API does not have, and its JSON branch
 * returns a bare message. This mirrors {@see EnsureIdVerified} instead, so the
 * client gets the same shape for both gates and can branch on a stable code.
 */
class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Email verification required.',
                'code' => 'EMAIL_VERIFICATION_REQUIRED',
            ], 403);
        }

        return $next($request);
    }
}
